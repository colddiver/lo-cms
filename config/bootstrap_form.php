<?php
/**
 * FormHelper templates for Bootstrap 5. Classes an element can be given are not written here but
 * added as defaults by App\View\Helper\FormHelper, so that a `class` option replaces them.
 */
return [
    'errorClass' => 'is-invalid',
    'inputContainer' => '<div class="mb-3 {{type}}{{required}}">{{content}}{{help}}</div>',
    'inputContainerError' => '<div class="mb-3 {{type}}{{required}} is-invalid">{{content}}{{error}}{{help}}</div>',
    'label' => '<label{{attrs}}>{{text}}</label>',
    'input' => '<input type="{{type}}" name="{{name}}"{{attrs}}>',
    'textarea' => '<textarea name="{{name}}"{{attrs}}>{{value}}</textarea>',
    'select' => '<select name="{{name}}"{{attrs}}>{{content}}</select>',
    'selectMultiple' => '<select name="{{name}}[]" multiple="multiple"{{attrs}}>{{content}}</select>',
    'checkboxContainer' => '<div class="mb-3 form-check{{required}}">{{content}}{{help}}</div>',
    'checkboxContainerError' => '<div class="mb-3 form-check{{required}} is-invalid">{{content}}{{error}}{{help}}</div>',
    'checkbox' => '<input class="form-check-input" type="checkbox" name="{{name}}" value="{{value}}"{{attrs}}>',
    'nestingLabel' => '{{hidden}}{{input}}<label class="form-check-label"{{attrs}}>{{text}}</label>',
    'checkboxWrapper' => '<div class="form-check">{{label}}</div>',
    'radioWrapper' => '<div class="form-check">{{label}}</div>',
    'radio' => '<input class="form-check-input" type="radio" name="{{name}}" value="{{value}}"{{attrs}}>',
    'error' => '<div class="invalid-feedback d-block" id="{{id}}">{{content}}</div>',
    'help' => '<div class="form-text" id="{{id}}">{{content}}</div>',
    'submitContainer' => '<div class="mt-3">{{content}}</div>',
    'inputSubmit' => '<input type="{{type}}"{{attrs}}>',
    'button' => '<button{{attrs}}>{{text}}</button>',
    'fieldset' => '<fieldset{{attrs}}>{{content}}</fieldset>',
    'legend' => '<legend class="h5">{{text}}</legend>',
];
