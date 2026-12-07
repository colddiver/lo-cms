<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Command\I18nCheckCommand;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\TestSuite\TestCase;

class I18nCheckCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    public function testFindsLiteralText(): void
    {
        $template = <<<'HTML'
<?php $x = 'not visible'; ?>
<h1><?= __('Fine') ?></h1>
<p>
    Hard-coded text
</p>
<input placeholder="Type here" value="42">
<button title="<?= h(__('Ok')) ?>">&times;</button>
<!-- a comment -->
<script>var s = 'ignored';</script>
HTML;
        $found = (new I18nCheckCommand())->literalText($template);
        $this->assertSame([[4, 'Hard-coded text'], [6, 'Type here']], $found);
    }

    public function testRepositoryIsClean(): void
    {
        $this->exec('i18n_check');
        $this->assertExitSuccess();
    }
}
