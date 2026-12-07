<?php
/**
 * @var \App\View\AppView $this
 * @var string $message
 * @var string $url
 */
use Cake\Core\Configure;

$this->layout = 'error';
if (Configure::read('debug')) {
    $this->layout = 'dev_error';
    $this->assign('title', $message);
    $this->assign('templateName', 'error400.php');
    $this->start('file');
    echo $this->element('auto_table_warning');
    $this->end();
}
$this->assign('title', __('Page not available'));
?>
<h1 class="h3"><?= h(__('Page not available')) ?></h1>
<p class="text-body-secondary"><?= h($message) ?></p>
