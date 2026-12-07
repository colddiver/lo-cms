<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\I18n\Locales;
use App\Service\Content\Markdown;
use App\Service\Publications\Publisher;
use Cake\Http\Response;

/**
 * Publication settings: the copyright or licence page printed after the cover of every manual,
 * in each active language.
 */
class PublicationsController extends AppController
{
    /**
     * @return \Cake\Http\Response|null
     */
    public function settings(): ?Response
    {
        /** @var \App\Model\Table\SettingsTable $settings */
        $settings = $this->fetchTable('Settings');
        $licence = (array)$settings->getValue(Publisher::LICENCE_SETTING, []);
        if ($this->request->is(['post', 'put'])) {
            $posted = (array)$this->request->getData('licence');
            $value = [];
            foreach (array_keys(Locales::active()) as $locale) {
                $text = trim((string)($posted[$locale] ?? ''));
                if ($text !== '') {
                    $value[$locale] = mb_substr($text, 0, 20000);
                }
            }
            $settings->setValue(Publisher::LICENCE_SETTING, $value);
            $this->Flash->success(__('Publication settings saved.'));

            return $this->redirect(['action' => 'settings']);
        }
        $this->set('licence', $licence);
        $this->set('previews', array_map(fn($text) => (new Markdown(null, 1))->render((string)$text), $licence));

        return null;
    }
}
