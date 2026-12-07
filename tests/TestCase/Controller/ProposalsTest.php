<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Ai\Provider\FixtureProvider;
use App\Model\Entity\User;
use App\Service\Assistant\Proposals;
use App\Service\Competencies\ReferenceDataset;
use App\Test\TestCase\IntegrationCase;

/**
 * The assistant's proposals: the drafting tools, the review screen, and what accepting, editing
 * and discarding an item do. Model turns come from the fixture provider.
 */
class ProposalsTest extends IntegrationCase
{
    private User $instructor;

    protected function setUp(): void
    {
        parent::setUp();
        $dataset = new ReferenceDataset();
        $dataset->load();
        $dataset->loadCourseware();
        FixtureProvider::reset();
        putenv('AI_CONNECTION_1_TYPE=fixture');
        putenv('AI_CONNECTION_1_MODEL=recorded');
        putenv('AI_CATEGORY_ASSISTANT=1');
    }

    protected function tearDown(): void
    {
        foreach (['AI_CONNECTION_1_TYPE', 'AI_CONNECTION_1_MODEL', 'AI_CATEGORY_ASSISTANT'] as $name) {
            putenv($name);
        }
        parent::tearDown();
    }

    private function signInInstructor(): void
    {
        $this->instructor = $this->signIn('instructor');
        $memberships = $this->fetchTable('UnitMemberships');
        $memberships->saveOrFail($memberships->newEntity([
            'user_id' => $this->instructor->id,
            'unit_id' => $this->unit(),
            'role' => 'instructor',
        ]));
    }

    private function unit(): int
    {
        return (int)$this->fetchTable('Units')->find()->where(['key' => 'training'])->firstOrFail()->get('id');
    }

    private function competency(string $key): int
    {
        return (int)$this->fetchTable('Competencies')->find()->where(['key' => $key])->firstOrFail()->get('id');
    }

    private function learningObject(string $title): int
    {
        return (int)$this->fetchTable('LearningObjects')->find()->where(['LearningObjects.title' => $title])->firstOrFail()->get('id');
    }

    private function json(): array
    {
        return (array)json_decode((string)$this->_response->getBody(), true);
    }

    /**
     * Ask the assistant; it calls one tool, then answers.
     *
     * @return array{content: string, error: bool} The tool's result
     */
    private function ask(string $tool, array $input): array
    {
        FixtureProvider::queue('assistant', (string)json_encode(['text' => '', 'calls' => [['name' => $tool, 'input' => $input]]]));
        FixtureProvider::queue('assistant', (string)json_encode(['text' => 'Review it.']));
        $this->post('/assistant/ask', ['message' => 'Draft it.']);
        $this->assertResponseOk();
        $transcript = end(FixtureProvider::$chats)['transcript'];

        return end($transcript)['results'][0];
    }

    private function proposeObjects(): array
    {
        return $this->ask('propose_learning_objects', [
            'title' => 'Learning objects for the alarm and the warden',
            'items' => [
                ['competency_id' => $this->competency('fire-alarm'), 'title' => 'When the alarm sounds', 'reference_information' => 'Stop, *listen*, leave.', 'note' => 'None yet.'],
                ['competency_id' => $this->competency('warden-role'), 'title' => 'The warden', 'reference_information' => 'The warden leads.', 'instructor_information' => 'Ask who the warden is.'],
            ],
        ]);
    }

    private function items(): array
    {
        return $this->fetchTable('AiProposalItems')->find()->orderByAsc('id')->all()->toList();
    }

    public function testReadersAreNotOfferedTheDraftingTools(): void
    {
        $this->signIn('reader');
        $result = $this->ask('propose_learning_objects', ['title' => 'x', 'items' => []]);
        $this->assertTrue($result['error']);
        $this->assertCount(7, FixtureProvider::$chats[0]['tools']);
        $this->assertStringContainsString('You cannot change anything', FixtureProvider::$chats[0]['system']);
        $this->assertSame(0, $this->fetchTable('AiProposals')->find()->count());
    }

    public function testLearningObjectsAreProposedAndAccepted(): void
    {
        $this->signInInstructor();
        $result = $this->proposeObjects();
        $this->assertFalse($result['error'], $result['content']);
        $this->assertCount(9, FixtureProvider::$chats[0]['tools']);
        $proposal = $this->fetchTable('AiProposals')->find()->firstOrFail();
        $data = json_decode($result['content'], true);
        $this->assertSame('/proposals/view/' . $proposal->get('id'), $data['review_url']);
        $this->assertSame(2, $data['items']);
        // The panel links to the review.
        $this->assertSame('/proposals/view/' . $proposal->get('id'), $this->json()['messages'][1]['url']);
        $this->assertSame('Learning objects for the alarm and the warden', $this->json()['messages'][1]['detail']);

        $this->get('/proposals');
        $this->assertResponseContains('Learning objects for the alarm and the warden');
        $this->assertResponseContains('2 to review');
        $this->get('/proposals/view/' . $proposal->get('id'));
        $this->assertResponseOk();
        $this->assertResponseContains('New learning object: When the alarm sounds');
        $this->assertResponseContains('<em>listen</em>');
        $this->assertResponseContains('Why: None yet.');

        [$first, $second] = $this->items();
        $this->post('/proposals/accept/' . $first->get('id'));
        $this->assertRedirectContains('/proposals/view/' . $proposal->get('id'));
        $this->assertFlashMessage('Accepted and saved.');
        $object = $this->fetchTable('LearningObjects')->find()->contain(['Units'])->where(['LearningObjects.title' => 'When the alarm sounds'])->firstOrFail();
        $this->assertSame($this->competency('fire-alarm'), (int)$object->get('competency_id'));
        $this->assertSame([$this->unit()], $object->unitIds());
        $revision = $this->fetchTable('Revisions')->find()->where(['source' => 'LearningObjects', 'foreign_key' => (string)$object->get('id')])->firstOrFail();
        $this->assertSame($first->get('ai_run_id'), $revision->get('ai_run_id'));
        $this->assertSame('Proposed by the assistant', $revision->get('comment'));
        $first = $this->fetchTable('AiProposalItems')->get($first->get('id'));
        $this->assertSame(Proposals::ACCEPTED, $first->get('status'));
        $this->assertSame((int)$object->get('id'), $first->get('result_id'));
        $this->assertSame($this->instructor->id, $first->get('decided_by'));

        // Accepting twice does nothing more.
        $this->post('/proposals/accept/' . $first->get('id'));
        $this->assertFlashMessage('This item has already been decided.');

        $this->post('/proposals/discard/' . $second->get('id'));
        $this->assertSame(Proposals::CLOSED, $this->fetchTable('AiProposals')->get($proposal->get('id'))->get('status'));
        $this->assertFalse($this->fetchTable('LearningObjects')->exists(['LearningObjects.title' => 'The warden']));
    }

    public function testBadProposalsAreRefusedToTheModel(): void
    {
        $this->signInInstructor();
        $result = $this->ask('propose_learning_objects', ['title' => 'x', 'items' => [
            ['competency_id' => $this->competency('pass-technique') + 100000, 'title' => 'x', 'reference_information' => 'x'],
        ]]);
        $this->assertTrue($result['error']);
        $this->assertStringContainsString('not an active sub-competency', $result['content']);

        $object = $this->learningObject('The PASS technique');
        $result = $this->ask('propose_changes', ['title' => 'x', 'items' => [['type' => 'LearningObjects', 'id' => $object, 'fields' => ['owner' => 'me']]]]);
        $this->assertTrue($result['error']);
        $this->assertStringContainsString('has no text field owner', $result['content']);

        $result = $this->ask('propose_changes', ['title' => 'x', 'items' => [['type' => 'Exams', 'id' => 1, 'fields' => ['learner_copy' => 'x']]]]);
        $this->assertStringContainsString('do not allow Exams', $result['content']);
        $this->assertSame(0, $this->fetchTable('AiProposals')->find()->count());
    }

    public function testAChangeIsShownAgainstTheDocumentAndAccepted(): void
    {
        $this->signInInstructor();
        $object = $this->learningObject('The PASS technique');
        $before = (string)$this->fetchTable('LearningObjects')->find('forEditing')->where(['LearningObjects.id' => $object])->firstOrFail()->get('reference_information');
        $result = $this->ask('propose_changes', ['title' => 'Clearer PASS', 'items' => [
            ['type' => 'LearningObjects', 'id' => $object, 'fields' => ['reference_information' => $before . "\n\nPractise it twice.", 'title' => 'The PASS technique'], 'note' => 'Practice helps.'],
        ]]);
        $this->assertFalse($result['error'], $result['content']);
        [$item] = $this->items();
        // The title was unchanged: it is not part of the change.
        $this->assertSame(['reference_information'], array_keys($item->payloadData()));

        $this->get('/proposals/view/' . $item->get('ai_proposal_id'));
        $this->assertResponseContains('Change:');
        $this->assertResponseContains('<ins>');

        $this->post('/proposals/accept/' . $item->get('id'));
        $this->assertFlashMessage('Accepted and saved.');
        $saved = $this->fetchTable('LearningObjects')->find('forEditing')->where(['LearningObjects.id' => $object])->firstOrFail();
        $this->assertStringEndsWith('Practise it twice.', (string)$saved->get('reference_information'));
    }

    public function testAChangeIsRefusedWhenTheDocumentChangedOrIsLocked(): void
    {
        $this->signInInstructor();
        $object = $this->learningObject('The PASS technique');
        $this->ask('propose_changes', ['title' => 'Shorter', 'items' => [
            ['type' => 'LearningObjects', 'id' => $object, 'fields' => ['reference_information' => 'Pull, aim, squeeze, sweep.']],
        ]]);
        [$item] = $this->items();

        $locks = $this->fetchTable('EditLocks');
        $other = $this->fetchTable('Users')->find()->where(['id !=' => $this->instructor->id])->first()
            ?? $this->fetchTable('Users')->saveOrFail($this->fetchTable('Users')->newEntity(
                ['username' => 'other', 'email' => 'other@example.org', 'password' => 'a-long-test-password', 'active' => true],
                ['accessibleFields' => ['*' => true], 'validate' => false],
            ));
        $locks->acquire('LearningObjects', $object, (string)$other->get('id'));
        $this->post('/proposals/accept/' . $item->get('id'));
        $this->assertFlashMessage('Someone is editing this document. Try again when they are done, or edit the proposal.');
        $locks->release('LearningObjects', $object, (string)$other->get('id'));

        $table = $this->fetchTable('LearningObjects');
        $document = $table->find('forEditing')->where(['LearningObjects.id' => $object])->firstOrFail();
        $table->saveOrFail($table->patchEntity($document, ['reference_information' => 'Someone else wrote this.'], ['fields' => ['reference_information']]));
        $this->post('/proposals/accept/' . $item->get('id'));
        $this->assertFlashMessage('The document has changed since this was proposed. Edit the proposal to see both.');
        $this->assertSame(Proposals::PENDING, $this->fetchTable('AiProposalItems')->get($item->get('id'))->get('status'));
    }

    public function testAnItemIsEditedInTheRecordsForm(): void
    {
        $this->signInInstructor();
        $this->proposeObjects();
        [$first] = $this->items();
        $this->get('/proposals/edit/' . $first->get('id'));
        $this->assertRedirectContains('/learning-objects/add?proposal_item=' . $first->get('id'));
        $this->get('/learning-objects/add?proposal_item=' . $first->get('id'));
        $this->assertResponseOk();
        $this->assertResponseContains('id="proposal-notice"');
        $this->assertResponseContains('value="When the alarm sounds"');
        $this->assertResponseContains('name="proposal_item" value="' . $first->get('id') . '"');

        $this->post('/learning-objects/add', [
            'title' => 'Alarm: what to do',
            'reference_locale' => 'en_CA',
            'competency_id' => $this->competency('fire-alarm'),
            'reference_information' => 'Stop, listen, leave.',
            'units' => ['_ids' => [$this->unit()]],
            'proposal_item' => $first->get('id'),
            'ai_run_id' => $first->get('ai_run_id'),
        ]);
        $this->assertRedirectContains('/learning-objects/view/');
        $first = $this->fetchTable('AiProposalItems')->get($first->get('id'));
        $this->assertSame(Proposals::EDITED, $first->get('status'));
        $this->assertSame($this->learningObject('Alarm: what to do'), $first->get('result_id'));
    }

    public function testProposalsAreTheirPersonsOwn(): void
    {
        $this->signInInstructor();
        $this->proposeObjects();
        [$first] = $this->items();
        $other = $this->signIn('instructor', ['username' => 'other-instructor', 'email' => 'other@example.org']);
        $memberships = $this->fetchTable('UnitMemberships');
        $memberships->saveOrFail($memberships->newEntity(['user_id' => $other->id, 'unit_id' => $this->unit(), 'role' => 'instructor']));
        $this->get('/proposals/view/' . $first->get('ai_proposal_id'));
        $this->assertResponseCode(404);
        $this->post('/proposals/accept/' . $first->get('id'));
        $this->assertResponseCode(404);
        $this->get('/learning-objects/add?proposal_item=' . $first->get('id'));
        $this->assertResponseNotContains('proposal-notice');
        $this->get('/proposals');
        $this->assertResponseContains('No proposals yet.');
    }
}
