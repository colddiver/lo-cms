<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\TestSuite\TestCase;

class HelpAuditCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    public function testRepositoryManualIsComplete(): void
    {
        $this->exec('help_audit');
        $this->assertExitSuccess();
        $this->assertOutputContains('The help manual is complete');
    }

    public function testFindsEveryKindOfProblem(): void
    {
        $this->exec('help_audit --root ' . TESTS . 'Fixture/help --templates ' . TESTS . 'Fixture/help-templates');
        $this->assertExitError();
        foreach (
            [
            'Topic directory not in the manifest: orphan',
            'english-only: missing fr.md',
            'english-only/en.md: no # heading',
            'english-only: icon "book" is not a Bootstrap Icons name',
            'english-only: section "Not a section" is not in the catalogue',
            'typo-audience: unknown audience "admni"',
            'good-topic/en.md: figure not found: figures/missing.svg',
            'good-topic: figure nothing refers to: figures/unused.svg',
            'good-topic/fr.md: screenshot not named for this language: figures/screen.en.png',
            'label not in the default catalogue: "No such message anywhere"',
            'help link to a section missing from good-topic/en.md: #nowhere',
            'help link to a topic that does not exist: no-such-topic',
            ] as $expected
        ) {
            $this->assertErrorContains($expected);
        }
        $errors = implode("\n", $this->_err->messages());
        $this->assertStringNotContainsString('#saving', $errors);
        $this->assertStringNotContainsString('Not a token', $errors);
        $this->assertStringNotContainsString('planned-later', $errors);
        $this->assertStringNotContainsString('good-topic/en.md: screenshot', $errors);
    }
}
