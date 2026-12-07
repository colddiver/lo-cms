<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Entity\Review;
use App\Model\Entity\User;
use App\Policy\AccessPolicy;
use App\Service\Competencies\ReferenceDataset;
use App\Service\CurrentUser;
use App\Service\Publications\ManualContent;
use App\Service\Reviews\Reviews;
use App\Test\TestCase\IntegrationCase;
use Cake\I18n\I18n;
use Cake\TestSuite\EmailTrait;

/**
 * The review of courseware: asking, deciding, the thread, who may take which step, email notices,
 * and official manuals printing approved revisions.
 */
class ReviewsTest extends IntegrationCase
{
    use EmailTrait;

    private User $author;
    private User $peer;
    private int $object;

    protected function setUp(): void
    {
        parent::setUp();
        $dataset = new ReferenceDataset();
        $dataset->load();
        $dataset->loadCourseware();
        $this->author = $this->user('author', 'instructor', 'training');
        $this->peer = $this->user('peer', 'instructor', 'training');
        $this->object = (int)$this->fetchTable('LearningObjects')->find()->where(['LearningObjects.title' => 'The PASS technique'])->firstOrFail()->get('id');
    }

    private function user(string $name, string $role, ?string $unit): User
    {
        $users = $this->fetchTable('Users');
        $user = $users->newEntity([
            'username' => $name,
            'email' => $name . '@example.org',
            'password' => 'a-long-test-password',
            'active' => true,
            'role' => $role,
            'locale' => 'en_CA',
        ], ['accessibleFields' => ['*' => true], 'validate' => false]);
        $users->saveOrFail($user);
        if ($unit !== null) {
            $memberships = $this->fetchTable('UnitMemberships');
            $unitId = $this->fetchTable('Units')->find()->where(['key' => $unit])->firstOrFail()->get('id');
            $memberships->saveOrFail($memberships->newEntity(['user_id' => $user->id, 'unit_id' => $unitId, 'role' => 'instructor']));
        }
        assert($user instanceof User);

        return $user;
    }

    private function as(User $user): void
    {
        $this->session(['Auth' => $this->fetchTable('Users')->get($user->id)]);
    }

    /**
     * Save the learning object's reference information as this user (a new revision).
     */
    private function edit(User $user, string $text): int
    {
        CurrentUser::actAs($user->id, function () use ($text): void {
            $table = $this->fetchTable('LearningObjects');
            $document = $table->find('forEditing')->where(['LearningObjects.id' => $this->object])->firstOrFail();
            $table->saveOrFail($table->patchEntity($document, ['reference_information' => $text], ['fields' => ['reference_information']]));
        });

        return (int)(new Reviews(new AccessPolicy(), null, null))->currentRevision('LearningObjects', $this->object);
    }

    private function review(): Review
    {
        return $this->fetchTable('Reviews')->find()->orderByDesc('id')->firstOrFail();
    }

    public function testAReviewIsAskedForApprovedAndShownOnTheDocument(): void
    {
        $revision = $this->edit($this->author, 'Pull, aim, squeeze, sweep.');
        $this->as($this->author);
        $this->get('/learning-objects/view/' . $this->object);
        $this->assertResponseContains('Not yet approved');
        $this->assertResponseContains('id="ask-review"');
        // The author cannot review their own revision.
        $this->assertResponseNotContains('<option value="' . $this->author->id . '"');
        $this->assertResponseContains('<option value="' . $this->peer->id . '">peer</option>');

        $this->post('/reviews/request/LearningObjects/' . $this->object, ['reviewer_id' => $this->peer->id, 'comment' => 'The steps are new.']);
        $review = $this->review();
        $this->assertRedirect('/reviews/view/' . $review->id);
        $this->assertSame(Reviews::REQUESTED, $review->status);
        $this->assertSame($revision, $review->revision_number);
        $this->assertMailSentTo('peer@example.org');
        $this->assertMailContains('author asks you to review “The PASS technique”.');
        $this->assertMailContains('/reviews/view/' . $review->id);

        // The author sees the review but cannot decide it.
        $this->get('/reviews/view/' . $review->id);
        $this->assertResponseContains('The steps are new.');
        $this->assertResponseNotContains('id="decide"');
        $this->post('/reviews/decide/' . $review->id, ['decision' => 'approved', 'revision' => $revision]);
        $this->assertFlashMessage('You cannot decide this review: it needs another instructor of its units, or a publisher, who has not edited it since its last approval.');

        $this->as($this->peer);
        $this->get('/reviews');
        $this->assertResponseContains('The PASS technique');
        $this->get('/reviews/view/' . $review->id);
        $this->assertResponseContains('id="decide"');
        $this->assertResponseContains('It has never been approved');
        $this->post('/reviews/decide/' . $review->id, ['decision' => 'approved', 'revision' => $revision, 'comment' => 'Clear.']);
        $this->assertFlashMessage('Approved.');
        $this->assertSame(Reviews::APPROVED, $this->review()->status);
        $this->assertMailSentTo('author@example.org');
        $this->assertMailContains('peer approved revision ' . $revision . ' of “The PASS technique”.');

        $this->get('/learning-objects/view/' . $this->object);
        $this->assertResponseContains('Revision ' . $revision . ', by peer');
        $this->assertResponseNotContains('id="ask-review"');

        // A newer revision is shown as not approved, and compared with the approved one.
        $next = $this->edit($this->author, 'Pull the pin, aim low, squeeze, sweep.');
        $this->as($this->author);
        $this->get('/learning-objects/view/' . $this->object);
        $this->assertResponseContains('Changed since: revision ' . $next . ' is not approved yet.');
        $this->post('/reviews/request/LearningObjects/' . $this->object, []);
        $this->assertMailSentTo('peer@example.org');
        $this->as($this->peer);
        $this->get('/reviews/view/' . $this->review()->id);
        $this->assertResponseContains('What changed since the approved revision ' . $revision);
        $this->assertResponseContains('<ins>');
    }

    public function testAnApprovalOfAnOlderRevisionIsRefused(): void
    {
        $first = $this->edit($this->author, 'One.');
        $this->as($this->author);
        $this->post('/reviews/request/LearningObjects/' . $this->object, []);
        $this->edit($this->author, 'Two.');
        $this->as($this->peer);
        $this->post('/reviews/decide/' . $this->review()->id, ['decision' => 'approved', 'revision' => $first]);
        $this->assertFlashMessage('A newer revision was saved since you opened the review. Read it, then decide.');
        $this->assertSame(Reviews::REQUESTED, $this->review()->status);
    }

    public function testChangesCommentsAndWithdrawal(): void
    {
        $this->edit($this->author, 'One.');
        $this->as($this->author);
        $this->post('/reviews/request/LearningObjects/' . $this->object, []);
        $review = $this->review();
        // One open review at a time.
        $this->post('/reviews/request/LearningObjects/' . $this->object, []);
        $this->assertFlashMessage('A review is already open for this document.');

        $this->as($this->peer);
        $this->post('/reviews/decide/' . $review->id, ['decision' => 'changes_requested', 'comment' => '']);
        $this->assertFlashMessage('Say what should change.');
        $this->post('/reviews/comment/' . $review->id, ['body' => 'Is “aim” at the base?']);
        $this->assertMailSentTo('author@example.org');
        $this->assertMailContains('Is “aim” at the base?');
        $this->post('/reviews/decide/' . $review->id, ['decision' => 'changes_requested', 'comment' => 'Say where to aim.']);
        $this->assertSame(Reviews::CHANGES, $this->review()->status);

        $this->as($this->author);
        $this->get('/learning-objects/view/' . $this->object);
        $this->assertResponseContains('peer asked for changes.');
        $this->post('/reviews/request/LearningObjects/' . $this->object, []);
        $this->post('/reviews/withdraw/' . $this->review()->id);
        $this->assertSame(Reviews::WITHDRAWN, $this->review()->status);
        $this->get('/reviews/view/' . $review->id);
        $this->assertResponseContains('Say where to aim.');
        $this->assertResponseContains('Is “aim” at the base?');
    }

    public function testWhoMayTakePart(): void
    {
        $this->edit($this->author, 'One.');
        $this->as($this->author);
        $this->post('/reviews/request/LearningObjects/' . $this->object, []);
        $review = $this->review();

        $this->as($this->user('reader', 'reader', null));
        $this->get('/reviews/view/' . $review->id);
        $this->assertResponseCode(404);

        $outsider = $this->user('outsider', 'instructor', null);
        $this->as($outsider);
        $this->post('/reviews/decide/' . $review->id, ['decision' => 'approved', 'revision' => $review->revision_number]);
        $this->assertSame(Reviews::REQUESTED, $this->review()->status);
        $this->get('/reviews');
        $this->assertResponseContains('Nothing waits for your review.');

        // A publisher may decide.
        $this->as($this->user('publisher', 'publisher', null));
        $this->post('/reviews/decide/' . $review->id, ['decision' => 'approved', 'revision' => $review->revision_number]);
        $this->assertSame(Reviews::APPROVED, $this->review()->status);
    }

    public function testADeletedDocumentTakesItsReviewsWithIt(): void
    {
        $this->edit($this->author, 'One.');
        $this->as($this->author);
        $this->post('/reviews/request/LearningObjects/' . $this->object, []);
        // Free it from the activities and outlines that use it, so that it may be deleted.
        $this->fetchTable('LearningActivityObjects')->deleteAll(['learning_object_id' => $this->object]);
        $this->fetchTable('CourseOutlineItems')->deleteAll(['learning_object_id' => $this->object]);
        $table = $this->fetchTable('LearningObjects');
        $table->deleteOrFail($table->get($this->object));
        $this->assertSame(0, $this->fetchTable('Reviews')->find()->count());
        $this->assertSame(0, $this->fetchTable('ReviewComments')->find()->count());
        $this->as($this->peer);
        $this->get('/reviews');
        $this->assertResponseOk();
    }

    public function testOfficialManualsPrintTheApprovedRevision(): void
    {
        $approved = $this->edit($this->author, 'Approved text.');
        $this->as($this->author);
        $this->post('/reviews/request/LearningObjects/' . $this->object, []);
        $this->as($this->peer);
        $this->post('/reviews/decide/' . $this->review()->id, ['decision' => 'approved', 'revision' => $approved]);
        $this->edit($this->author, 'Newer text, not approved.');

        $course = (int)$this->fetchTable('Courses')->find()->firstOrFail()->get('id');
        I18n::setLocale('en_CA');
        $find = function (array $content) {
            foreach ($content['groups'] as $group) {
                foreach ($group['entries'] as $entry) {
                    foreach ($entry['object'] !== null ? [$entry['object']] : $entry['objects'] as $object) {
                        if ((int)$object->get('id') === $this->object) {
                            return $object;
                        }
                    }
                }
            }

            return null;
        };
        $official = (new ManualContent())->build($course, 'reference', true);
        $this->assertSame('Approved text.', $find($official)->get('reference_information'));
        $this->assertContains('Learning object “The PASS technique”: revision ' . ($approved + 1) . ' is not approved; the approved revision ' . $approved . ' is printed.', $official['warnings']);
        $item = array_values(array_filter($official['items'], fn($i) => $i['source'] === 'LearningObjects' && $i['foreign_key'] === $this->object))[0];
        $this->assertSame($approved, $item['revision']);
        $this->assertNotEmpty(array_filter($official['warnings'], fn($w) => str_contains($w, 'has never been approved')));

        $draft = (new ManualContent())->build($course, 'reference');
        $this->assertSame('Newer text, not approved.', $find($draft)->get('reference_information'));
        $this->assertEmpty(array_filter($draft['warnings'], fn($w) => str_contains($w, 'approved')));

        // In French, the approved revision's translation is printed.
        I18n::setLocale('fr_CA');
        $french = (new ManualContent())->build($course, 'reference', true);
        $this->assertStringContainsString('PASS', (string)$find($french)->get('title'));
        $this->assertNotSame('Approved text.', $find($french)->get('reference_information'));
        I18n::setLocale('en_CA');
    }
}
