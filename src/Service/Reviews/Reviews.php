<?php
declare(strict_types=1);

namespace App\Service\Reviews;

use App\Model\Behavior\RevisionsBehavior;
use App\Model\Entity\Document;
use App\Model\Entity\Review;
use App\Model\Table\DocumentsTable;
use App\Policy\AccessPolicy;
use App\Policy\Roles;
use App\Service\Search\CoursewareSearch;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * The review of courseware.
 *
 * - An author (anyone who may edit the document) asks for its latest revision to be reviewed,
 *   naming a reviewer or not. One review is open per document at a time.
 * - A reviewer is another instructor of one of the document's units, or a publisher; never
 *   someone who saved the document since its last approval (the authors of what is reviewed).
 * - The reviewer reads what changed since the approved revision, comments, and approves the
 *   revision they read (refused if a newer one was saved meanwhile) or asks for changes. The
 *   author may withdraw the request. Every step is kept in the review's thread.
 * - A document's approved revision is the revision of its latest approved review. An official
 *   manual prints it (App\Service\Publications\ManualContent); a draft manual prints the latest.
 *
 * Notices go out by email (App\Service\Reviews\ReviewNotices); a failed email never fails a step.
 */
class Reviews
{
    use LocatorAwareTrait;

    public const REQUESTED = 'requested';
    public const APPROVED = 'approved';
    public const CHANGES = 'changes_requested';
    public const WITHDRAWN = 'withdrawn';

    public const COMMENT = 'comment';

    /**
     * @param \App\Policy\AccessPolicy $policy Access rules
     * @param array<string, mixed>|null $user The person acting
     * @param \App\Service\Reviews\ReviewNotices|null $notices Email notices (none in some tests)
     */
    public function __construct(
        private readonly AccessPolicy $policy,
        private readonly ?array $user,
        private readonly ?ReviewNotices $notices = new ReviewNotices(),
    ) {
    }

    /**
     * Status names in the current locale.
     *
     * @return array<string, string>
     */
    public static function statusNames(): array
    {
        return [
            self::REQUESTED => __('Review requested'),
            self::APPROVED => __('Approved'),
            self::CHANGES => __('Changes requested'),
            self::WITHDRAWN => __('Request withdrawn'),
        ];
    }

    /**
     * Whether a record type goes through review.
     *
     * @param string $source Table alias
     * @return bool
     */
    public static function isReviewed(string $source): bool
    {
        return isset(CoursewareSearch::TYPES[$source]);
    }

    /**
     * Where a document stands: its latest published revision, its approved revision (with who
     * and when), its open review, and its latest review.
     *
     * @param string $source Table alias
     * @param int $id Document id
     * @return array{current: int|null, approved: \App\Model\Entity\Review|null, open: \App\Model\Entity\Review|null, latest: \App\Model\Entity\Review|null}
     */
    public function state(string $source, int $id): array
    {
        $reviews = $this->fetchTable('Reviews')->find()
            ->contain(['Requesters', 'Reviewers', 'Deciders'])
            ->where(['Reviews.source' => $source, 'Reviews.foreign_key' => $id])
            ->orderByDesc('Reviews.id')
            ->all()
            ->toList();
        $approved = null;
        $open = null;
        foreach ($reviews as $review) {
            assert($review instanceof Review);
            $approved ??= $review->status === self::APPROVED ? $review : null;
            $open ??= $review->status === self::REQUESTED ? $review : null;
        }
        $latest = $reviews[0] ?? null;

        return ['current' => $this->currentRevision($source, $id), 'approved' => $approved, 'open' => $open, 'latest' => $latest];
    }

    /**
     * The approved revision of each document.
     *
     * @param string $source Table alias
     * @param list<int> $ids Document ids
     * @return array<int, int> id => revision number
     */
    public function approvedRevisions(string $source, array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $out = [];
        $rows = $this->fetchTable('Reviews')->find()
            ->select(['foreign_key', 'revision_number'])
            ->where(['source' => $source, 'foreign_key IN' => $ids, 'status' => self::APPROVED])
            ->orderByAsc('id')
            ->disableHydration()
            ->all();
        foreach ($rows as $row) {
            $out[(int)$row['foreign_key']] = (int)$row['revision_number'];
        }

        return $out;
    }

    /**
     * The newest published revision of a document.
     *
     * @param string $source Table alias
     * @param int $id Document id
     * @return int|null
     */
    public function currentRevision(string $source, int $id): ?int
    {
        $row = $this->fetchTable('Revisions')->find()
            ->select(['number'])
            ->where(['source' => $source, 'foreign_key' => (string)$id, 'status' => RevisionsBehavior::STATUS_PUBLISHED])
            ->orderByDesc('number')
            ->first();

        return $row === null ? null : (int)$row->get('number');
    }

    /**
     * Ask for the latest revision of a document to be reviewed.
     *
     * @param string $source Table alias
     * @param int $id Document id
     * @param string|null $reviewerId A reviewer named, or anyone who may review
     * @param string $comment What to look at
     * @return \App\Model\Entity\Review
     * @throws \App\Service\Reviews\ReviewError
     */
    public function request(string $source, int $id, ?string $reviewerId, string $comment): Review
    {
        $document = $this->document($source, $id);
        if (!$this->policy->canEditCourseware($this->user, $document->unitIds())) {
            throw new ReviewError(__('Only those who may edit a document can ask for its review.'));
        }
        $state = $this->state($source, $id);
        if ($state['open'] !== null) {
            throw new ReviewError(__('A review is already open for this document.'));
        }
        if ($state['current'] === null) {
            throw new ReviewError(__('Save the document first.'));
        }
        if ($state['approved'] !== null && $state['approved']->revision_number === $state['current']) {
            throw new ReviewError(__('This revision is already approved.'));
        }
        if ($reviewerId !== null && !array_key_exists($reviewerId, $this->eligibleReviewers($source, $id))) {
            throw new ReviewError(__('This person cannot review the document.'));
        }
        $reviews = $this->fetchTable('Reviews');
        $review = $reviews->newEntity([
            'source' => $source,
            'foreign_key' => $id,
            'revision_number' => $state['current'],
            'status' => self::REQUESTED,
            'requested_by' => $this->userId(),
            'reviewer_id' => $reviewerId,
        ], ['accessibleFields' => ['*' => true]]);
        $reviews->saveOrFail($review);
        assert($review instanceof Review);
        $this->log($review, self::REQUESTED, $comment);
        $recipients = $reviewerId !== null ? [$reviewerId] : array_keys($this->eligibleReviewers($source, $id, false));
        $this->notices?->requested($review, (string)$document->get('title'), $recipients);

        return $review;
    }

    /**
     * People who may review the document now: instructors of its units and publishers, except
     * those who saved it since its last approval.
     *
     * @param string $source Table alias
     * @param int $id Document id
     * @param bool $publishers Include publishers (left out of a request's notices: they would be
     *   told of every request in the organization)
     * @return array<string, string> user id => username
     */
    public function eligibleReviewers(string $source, int $id, bool $publishers = true): array
    {
        $document = $this->document($source, $id);
        $users = $this->fetchTable('Users');
        $instructors = $this->fetchTable('UnitMemberships')->find()
            ->select(['user_id'])
            ->where(['unit_id IN' => $document->unitIds() ?: [0], 'role' => Roles::UNIT_INSTRUCTOR]);
        $conditions = [['Users.id IN' => $instructors]];
        if ($publishers) {
            $conditions[] = ['Users.role IN' => [Roles::PUBLISHER, Roles::ADMIN]];
        }
        $list = $users->find()
            ->select(['id', 'username'])
            ->where(['Users.active' => true, 'OR' => $conditions])
            ->orderByAsc('Users.username')
            ->all()
            ->combine('id', 'username')
            ->toArray();
        foreach ($this->authorsSinceApproval($source, $id) as $author) {
            unset($list[$author]);
        }

        return array_map('strval', $list);
    }

    /**
     * Whether the person may decide this review.
     *
     * @param \App\Model\Entity\Review $review Review
     * @return bool
     */
    public function mayDecide(Review $review): bool
    {
        if ($review->status !== self::REQUESTED || $this->user === null) {
            return false;
        }
        $document = $this->document($review->source, $review->foreign_key);
        $allowed = $this->policy->hasRole($this->user, Roles::PUBLISHER) || $this->policy->isInstructorOf($this->user, $document->unitIds());

        return $allowed && !in_array($this->userId(), $this->authorsSinceApproval($review->source, $review->foreign_key), true);
    }

    /**
     * Whether the person may read and comment on this review: instructors of the document's
     * units, publishers, and those who may edit it.
     *
     * @param \App\Model\Entity\Review $review Review
     * @return bool
     */
    public function mayTakePart(Review $review): bool
    {
        $document = $this->document($review->source, $review->foreign_key);

        return $this->policy->hasRole($this->user, Roles::PUBLISHER)
            || $this->policy->isInstructorOf($this->user, $document->unitIds())
            || $this->policy->canEditCourseware($this->user, $document->unitIds());
    }

    /**
     * Approve the revision the reviewer read.
     *
     * @param \App\Model\Entity\Review $review Open review
     * @param int $number The revision read
     * @param string $comment Comment, if any
     * @return void
     * @throws \App\Service\Reviews\ReviewError
     */
    public function approve(Review $review, int $number, string $comment = ''): void
    {
        $this->requireDecider($review);
        if ($this->currentRevision($review->source, $review->foreign_key) !== $number) {
            throw new ReviewError(__('A newer revision was saved since you opened the review. Read it, then decide.'));
        }
        $review->revision_number = $number;
        $this->decide($review, self::APPROVED, $comment);
    }

    /**
     * Ask for changes.
     *
     * @param \App\Model\Entity\Review $review Open review
     * @param string $comment What to change
     * @return void
     * @throws \App\Service\Reviews\ReviewError
     */
    public function requestChanges(Review $review, string $comment): void
    {
        $this->requireDecider($review);
        if (trim($comment) === '') {
            throw new ReviewError(__('Say what should change.'));
        }
        $this->decide($review, self::CHANGES, $comment);
    }

    /**
     * Withdraw a request: its requester, or someone who may edit the document.
     *
     * @param \App\Model\Entity\Review $review Open review
     * @return void
     * @throws \App\Service\Reviews\ReviewError
     */
    public function withdraw(Review $review): void
    {
        if ($review->status !== self::REQUESTED) {
            throw new ReviewError(__('This review is closed.'));
        }
        $document = $this->document($review->source, $review->foreign_key);
        if ($review->requested_by !== $this->userId() && !$this->policy->canEditCourseware($this->user, $document->unitIds())) {
            throw new ReviewError(__('Only those who may edit the document can withdraw the request.'));
        }
        $review->status = self::WITHDRAWN;
        $review->decided_by = $this->userId();
        $review->decided = new DateTime();
        $this->fetchTable('Reviews')->saveOrFail($review);
        $this->log($review, self::WITHDRAWN, '');
    }

    /**
     * Add a comment.
     *
     * @param \App\Model\Entity\Review $review Review
     * @param string $body Comment
     * @return void
     * @throws \App\Service\Reviews\ReviewError
     */
    public function comment(Review $review, string $body): void
    {
        if (!$this->mayTakePart($review)) {
            throw new ReviewError(__('You cannot take part in this review.'));
        }
        if (trim($body) === '') {
            throw new ReviewError(__('Write a comment first.'));
        }
        $this->log($review, self::COMMENT, $body);
        $this->notices?->commented($review, $this->title($review), $this->otherSide($review), trim($body));
    }

    /**
     * Open reviews this person may decide: named for them, or for anyone.
     *
     * @return list<\App\Model\Entity\Review>
     */
    public function toReview(): array
    {
        $open = $this->fetchTable('Reviews')->find()
            ->contain(['Requesters'])
            ->where(['Reviews.status' => self::REQUESTED, 'OR' => [['Reviews.reviewer_id IS' => null], ['Reviews.reviewer_id' => $this->userId()]]])
            ->orderByAsc('Reviews.created')
            ->all();
        $out = [];
        foreach ($open as $review) {
            assert($review instanceof Review);
            if ($this->mayDecide($review)) {
                $out[] = $review;
            }
        }

        return $out;
    }

    /**
     * Reviews this person asked for, newest first.
     *
     * @param int $limit At most
     * @return list<\App\Model\Entity\Review>
     */
    public function requested(int $limit = 30): array
    {
        $out = [];
        $rows = $this->fetchTable('Reviews')->find()
            ->contain(['Reviewers', 'Deciders'])
            ->where(['Reviews.requested_by' => $this->userId()])
            ->orderByDesc('Reviews.id')
            ->limit($limit)
            ->all();
        foreach ($rows as $review) {
            assert($review instanceof Review);
            $out[] = $review;
        }

        return $out;
    }

    /**
     * The document's title, in the current locale.
     *
     * @param \App\Model\Entity\Review $review Review
     * @return string
     */
    public function title(Review $review): string
    {
        return (string)$this->fetchTable($review->source)->find()
            ->where([$review->source . '.id' => $review->foreign_key])
            ->first()?->get('title');
    }

    /**
     * Those who saved published revisions since the last approved one.
     *
     * @param string $source Table alias
     * @param int $id Document id
     * @return list<string>
     */
    public function authorsSinceApproval(string $source, int $id): array
    {
        $approved = $this->approvedRevisions($source, [$id])[$id] ?? 0;

        return array_values(array_filter(array_unique(array_map('strval', $this->fetchTable('Revisions')->find()
            ->select(['created_by'])
            ->where([
                'source' => $source,
                'foreign_key' => (string)$id,
                'status' => RevisionsBehavior::STATUS_PUBLISHED,
                'number >' => $approved,
            ])
            ->all()
            ->extract('created_by')
            ->toList()))));
    }

    /**
     * @param \App\Model\Entity\Review $review Review
     * @param string $status Decision
     * @param string $comment Comment
     * @return void
     */
    private function decide(Review $review, string $status, string $comment): void
    {
        $review->status = $status;
        $review->decided_by = $this->userId();
        $review->decided = new DateTime();
        $this->fetchTable('Reviews')->saveOrFail($review);
        $this->log($review, $status, $comment);
        if ($review->requested_by !== null) {
            $this->notices?->decided($review, $this->title($review), [$review->requested_by], trim($comment));
        }
    }

    /**
     * @param \App\Model\Entity\Review $review Review
     * @return void
     * @throws \App\Service\Reviews\ReviewError
     */
    private function requireDecider(Review $review): void
    {
        if ($review->status !== self::REQUESTED) {
            throw new ReviewError(__('This review is closed.'));
        }
        if (!$this->mayDecide($review)) {
            throw new ReviewError(__(
                'You cannot decide this review: it needs another instructor of its units, or a publisher, who has not edited it since its last approval.',
            ));
        }
    }

    /**
     * Who to tell of a comment: the requester, the reviewer named or who decided, and those who
     * commented, except the writer.
     *
     * @param \App\Model\Entity\Review $review Review
     * @return list<string>
     */
    private function otherSide(Review $review): array
    {
        $ids = [$review->requested_by, $review->reviewer_id, $review->decided_by];
        foreach ($this->fetchTable('ReviewComments')->find()->select(['user_id'])->where(['review_id' => $review->id])->all() as $row) {
            $ids[] = $row->get('user_id');
        }

        return array_values(array_diff(array_unique(array_filter(array_map(fn($id) => $id === null ? '' : (string)$id, $ids))), [$this->userId()]));
    }

    /**
     * @param \App\Model\Entity\Review $review Review
     * @param string $kind What happened
     * @param string $body Comment
     * @return void
     */
    private function log(Review $review, string $kind, string $body): void
    {
        $comments = $this->fetchTable('ReviewComments');
        $comments->saveOrFail($comments->newEntity([
            'review_id' => $review->id,
            'user_id' => $this->userId() ?: null,
            'revision_number' => $this->currentRevision($review->source, $review->foreign_key),
            'kind' => $kind,
            'body' => trim($body) !== '' ? trim($body) : null,
        ], ['accessibleFields' => ['*' => true]]));
    }

    /**
     * @param string $source Table alias
     * @param int $id Document id
     * @return \App\Model\Entity\Document
     * @throws \App\Service\Reviews\ReviewError
     */
    private function document(string $source, int $id): Document
    {
        if (!self::isReviewed($source)) {
            throw new ReviewError(__('This kind of record is not reviewed.'));
        }
        $table = $this->fetchTable($source);
        assert($table instanceof DocumentsTable);
        $document = $table->find()->contain(['Units'])->where([$table->aliasField('id') => $id])->first();
        if (!$document instanceof Document) {
            throw new ReviewError(__('The document no longer exists.'));
        }

        return $document;
    }

    /**
     * @return string
     */
    private function userId(): string
    {
        return (string)($this->user['id'] ?? '');
    }
}
