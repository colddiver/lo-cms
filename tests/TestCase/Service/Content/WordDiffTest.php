<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Content;

use App\Service\Content\WordDiff;
use Cake\TestSuite\TestCase;

class WordDiffTest extends TestCase
{
    public function testKeptWordsStayAndChangedRunsReadAsOne(): void
    {
        $this->assertSame(
            'Pull the <del>pin and</del><ins>pin, then</ins> aim <del>low.</del><ins>at the base.</ins>',
            WordDiff::html('Pull the pin and aim low.', 'Pull the pin, then aim at the base.'),
        );
        $this->assertSame(
            '<del>The PASS technique</del><ins>PASS: pull, aim, squeeze, sweep</ins>',
            WordDiff::html('The PASS technique', 'PASS: pull, aim, squeeze, sweep'),
        );
    }

    public function testTextIsEscapedAndLinesKept(): void
    {
        $this->assertSame("a<ins> &lt;b&gt;</ins><br />\nc", WordDiff::html("a\nc", "a <b>\nc"));
        $this->assertSame('same', WordDiff::html('same', 'same'));
    }
}
