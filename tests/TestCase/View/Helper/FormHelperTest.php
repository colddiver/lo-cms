<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Helper;

use App\View\AppView;
use Cake\Form\Form;
use Cake\TestSuite\TestCase;

class FormHelperTest extends TestCase
{
    private AppView $view;

    protected function setUp(): void
    {
        parent::setUp();
        $this->view = new AppView();
    }

    public function testBootstrapClassesAreDefaultsThatAClassOptionReplaces(): void
    {
        $form = $this->view->Form;
        $form->create(null);
        $this->assertSame(1, substr_count($form->control('title'), 'class="form-control"'));
        $this->assertMatchesRegularExpression('/<label (for="title" )?class="form-label"/', $form->control('title'));

        $html = $form->control('title', ['label' => ['text' => 'Title', 'class' => 'visually-hidden'], 'class' => 'form-control font-monospace']);
        $this->assertMatchesRegularExpression('/<label (for="title" )?class="visually-hidden"/', $html);
        $this->assertStringContainsString('class="form-control font-monospace"', $html);
        $this->assertDoesNotMatchRegularExpression('/<[^>]+class="[^"]*"[^>]*class=/', $html, 'Two class attributes on one element');

        $this->assertStringContainsString('class="form-select"', $form->control('kind', ['options' => ['a' => 'A']]));
        $this->assertStringContainsString('class="btn btn-primary"', $form->button('Save'));
        $this->assertStringContainsString('<button class="btn btn-outline-primary"', $form->button('Save draft', ['class' => 'btn btn-outline-primary']));
        $this->assertStringContainsString('class="btn btn-primary"', $form->submit('Go'));
        $this->assertStringNotContainsString('class=', $form->hidden('id'));
    }

    public function testAControlWithAnErrorKeepsItsDefaultClass(): void
    {
        $context = new Form();
        $context->setErrors(['title' => ['_empty' => 'Required']]);
        $this->view->Form->create($context);
        $this->assertStringContainsString('class="form-control is-invalid"', $this->view->Form->control('title'));
    }
}
