<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Entity\Review;
use App\Model\Table\DocumentsTable;
use App\Service\Reviews\ReviewError;
use App\Service\Reviews\Reviews;
use App\Service\Search\CoursewareSearch;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * The review of courseware: the person's list (to review, asked for), one review with what
 * changed since the approved revision and its thread, and the steps (ask, comment, approve or
 * ask for changes, withdraw). The rules are in App\Service\Reviews\Reviews.
 */
class ReviewsController extends AppController
{
    /**
     * What the person has to review, and what they asked for.
     *
     * @return void
     */
    public function index(): void
    {
        $reviews = $this->reviews();
        $toReview = $reviews->toReview();
        $requested = $reviews->requested();
        $titles = [];
        foreach (array_merge($toReview, $requested) as $review) {
            $titles[$review->id] = $reviews->title($review);
        }
        $this->set(compact('toReview', 'requested', 'titles'));
        $this->set('typeNames', CoursewareSearch::typeNames());
        $this->set('statusNames', Reviews::statusNames());
    }

    /**
     * One review.
     *
     * @param string $id Review id
     * @return void
     */
    public function view(string $id): void
    {
        $review = $this->review($id);
        $reviews = $this->reviews();
        if (!$reviews->mayTakePart($review) && $review->requested_by !== $this->userId()) {
            throw new NotFoundException();
        }
        $table = $this->fetchTable($review->source);
        assert($table instanceof DocumentsTable);
        $state = $reviews->state($review->source, $review->foreign_key);
        $from = $review->status === Reviews::APPROVED
            ? $this->approvedBefore($review)
            : $state['approved']?->revision_number;
        $to = $review->status === Reviews::REQUESTED ? (int)$state['current'] : $review->revision_number;
        $changes = [];
        if ($from !== null && $from !== $to) {
            // What changed, without the keys that only identify rows.
            $changes = array_filter(
                $table->revisions()->compareRevisions($review->foreign_key, $from, $to),
                fn(array $change, string $key) => $change['changed'] && !preg_match('/(^|\.)(id|locale)$/', $key),
                ARRAY_FILTER_USE_BOTH,
            );
        }
        $this->set(compact('review', 'state', 'from', 'to', 'changes'));
        $this->set('title', $reviews->title($review));
        $this->set('controller', CoursewareSearch::TYPES[$review->source]);
        $this->set('typeName', CoursewareSearch::typeNames()[$review->source][0]);
        $this->set('mayDecide', $reviews->mayDecide($review));
        $this->set('mayComment', $reviews->mayTakePart($review));
        $this->set('statusNames', Reviews::statusNames());
        $this->set('thread', $this->fetchTable('ReviewComments')->find()
            ->contain(['Users'])
            ->where(['review_id' => $review->id])
            ->orderByAsc('ReviewComments.id')
            ->all()
            ->toList());
    }

    /**
     * Ask for a document's latest revision to be reviewed.
     *
     * @param string $source Table alias
     * @param string $id Document id
     * @return \Cake\Http\Response|null
     */
    public function request(string $source, string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        if (!Reviews::isReviewed($source)) {
            throw new NotFoundException();
        }
        $reviewer = (string)$this->request->getData('reviewer_id');
        try {
            $review = $this->reviews()->request($source, (int)$id, $reviewer !== '' ? $reviewer : null, (string)$this->request->getData('comment'));
            $this->Flash->success(__('Review requested.'));

            return $this->redirect(['action' => 'view', $review->id]);
        } catch (ReviewError $e) {
            $this->Flash->error($e->getMessage());
        }

        return $this->redirect(['controller' => CoursewareSearch::TYPES[$source], 'action' => 'view', $id]);
    }

    /**
     * Approve, or ask for changes.
     *
     * @param string $id Review id
     * @return \Cake\Http\Response|null
     */
    public function decide(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $review = $this->review($id);
        $comment = (string)$this->request->getData('comment');
        try {
            if ($this->request->getData('decision') === Reviews::APPROVED) {
                $this->reviews()->approve($review, (int)$this->request->getData('revision'), $comment);
                $this->Flash->success(__('Approved.'));
            } else {
                $this->reviews()->requestChanges($review, $comment);
                $this->Flash->success(__('Changes requested.'));
            }
        } catch (ReviewError $e) {
            $this->Flash->error($e->getMessage());
        }

        return $this->redirect(['action' => 'view', $review->id]);
    }

    /**
     * @param string $id Review id
     * @return \Cake\Http\Response|null
     */
    public function comment(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $review = $this->review($id);
        try {
            $this->reviews()->comment($review, (string)$this->request->getData('body'));
        } catch (ReviewError $e) {
            $this->Flash->error($e->getMessage());
        }

        return $this->redirect(['action' => 'view', $review->id, '#' => 'thread']);
    }

    /**
     * @param string $id Review id
     * @return \Cake\Http\Response|null
     */
    public function withdraw(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $review = $this->review($id);
        try {
            $this->reviews()->withdraw($review);
            $this->Flash->success(__('Request withdrawn.'));
        } catch (ReviewError $e) {
            $this->Flash->error($e->getMessage());
        }

        return $this->redirect(['action' => 'view', $review->id]);
    }

    /**
     * The revision approved before this approved review, if any.
     *
     * @param \App\Model\Entity\Review $review Approved review
     * @return int|null
     */
    private function approvedBefore(Review $review): ?int
    {
        $previous = $this->fetchTable('Reviews')->find()
            ->where([
                'source' => $review->source,
                'foreign_key' => $review->foreign_key,
                'status' => Reviews::APPROVED,
                'id <' => $review->id,
            ])
            ->orderByDesc('id')
            ->first();

        return $previous === null ? null : (int)$previous->get('revision_number');
    }

    /**
     * @param string $id Review id
     * @return \App\Model\Entity\Review
     */
    private function review(string $id): Review
    {
        $review = $this->fetchTable('Reviews')->find()
            ->contain(['Requesters', 'Reviewers', 'Deciders'])
            ->where(['Reviews.id' => (int)$id])
            ->first();
        if (!$review instanceof Review) {
            throw new NotFoundException();
        }

        return $review;
    }

    /**
     * @return \App\Service\Reviews\Reviews
     */
    private function reviews(): Reviews
    {
        return new Reviews($this->policy(), $this->userData());
    }

    /**
     * @return string
     */
    private function userId(): string
    {
        return (string)($this->userData()['id'] ?? '');
    }
}
