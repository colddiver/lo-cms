<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\Helper\FormHelper as CakeFormHelper;

/**
 * CakePHP's FormHelper with Bootstrap's classes as defaults rather than fixed in the templates
 * (config/bootstrap_form.php). A template that wrote `class="form-label"` before `{{attrs}}` gave
 * any element a template passed a class to two `class` attributes, and browsers keep the first:
 * `['class' => 'visually-hidden']` left a label visible, an outline button came out solid.
 *
 * A `class` option replaces the default, as it does for any other attribute. The error class
 * (the `errorClass` template: Bootstrap's `is-invalid`) is added to whichever class the control has. Checkboxes and radio
 * buttons keep theirs in the templates: their widgets render several inputs from one set of options.
 */
class FormHelper extends CakeFormHelper
{
    /**
     * @inheritDoc
     */
    public function widget(string $name, array $data = []): string
    {
        $default = match ($name) {
            'label' => 'form-label',
            'select', 'year' => 'form-select',
            'button' => 'btn btn-primary',
            'hidden', 'checkbox', 'radio', 'multicheckbox', 'nestingLabel' => null,
            default => 'form-control',
        };
        // A control with a validation error comes with the error class alone: keep the default too.
        $class = $data['class'] ?? null;
        if ($default !== null && ($class === null || $class === $this->templater()->get('errorClass'))) {
            $data['class'] = trim($default . ' ' . ($class ?? ''));
        }

        return parent::widget($name, $data);
    }

    /**
     * @inheritDoc
     */
    public function submit(?string $caption = null, array $options = []): string
    {
        return parent::submit($caption, $options + ['class' => 'btn btn-primary']);
    }
}
