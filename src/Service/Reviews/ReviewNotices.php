<?php
declare(strict_types=1);

namespace App\Service\Reviews;

use App\I18n\Locales;
use App\Model\Entity\Review;
use App\Service\CurrentUser;
use App\Service\Search\CoursewareSearch;
use Cake\I18n\I18n;
use Cake\Log\Log;
use Cake\Mailer\Mailer;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Routing\Router;
use Throwable;

/**
 * Email notices of reviews, each in its recipient's language, with a link to the review. A notice
 * that cannot be sent is logged: the review step it reports has happened all the same.
 */
class ReviewNotices
{
    use LocatorAwareTrait;

    /**
     * @param \App\Model\Entity\Review $review Review
     * @param string $title Document title
     * @param list<string> $recipients User ids
     * @return void
     */
    public function requested(Review $review, string $title, array $recipients): void
    {
        $this->send($review, $recipients, fn(string $by) => [
            __('Review requested: {0}', $title),
            __('{0} asks you to review “{1}”.', $by, $title),
        ]);
    }

    /**
     * @param \App\Model\Entity\Review $review Review
     * @param string $title Document title
     * @param list<string> $recipients User ids
     * @param string $comment Comment
     * @return void
     */
    public function decided(Review $review, string $title, array $recipients, string $comment): void
    {
        $this->send($review, $recipients, fn(string $by) => [
            $review->status === Reviews::APPROVED ? __('Approved: {0}', $title) : __('Changes requested: {0}', $title),
            ($review->status === Reviews::APPROVED
                ? __('{0} approved revision {1} of “{2}”.', $by, $review->revision_number, $title)
                : __('{0} asks for changes to “{1}”.', $by, $title))
                . ($comment !== '' ? "\n\n" . $comment : ''),
        ], (string)$review->decided_by);
    }

    /**
     * @param \App\Model\Entity\Review $review Review
     * @param string $title Document title
     * @param list<string> $recipients User ids
     * @param string $comment Comment
     * @return void
     */
    public function commented(Review $review, string $title, array $recipients, string $comment): void
    {
        $this->send($review, $recipients, fn(string $by) => [
            __('New comment: {0}', $title),
            __('{0} commented on the review of “{1}”:', $by, $title) . "\n\n" . $comment,
        ], null);
    }

    /**
     * @param \App\Model\Entity\Review $review Review
     * @param list<string> $recipients User ids
     * @param callable(string): array{0: string, 1: string} $message Subject and text, given who acted
     * @param string|null $actor Who acted (default: who asked)
     * @return void
     */
    private function send(Review $review, array $recipients, callable $message, ?string $actor = null): void
    {
        if (!$recipients) {
            return;
        }
        $users = $this->fetchTable('Users');
        $actorId = $actor ?? CurrentUser::id() ?? $review->requested_by;
        $by = $actorId !== null ? (string)$users->find()->select(['username'])->where(['id' => $actorId])->first()?->get('username') : '';
        $url = Router::url(['prefix' => false, 'plugin' => false, 'controller' => 'Reviews', 'action' => 'view', $review->id], true);
        $previous = I18n::getLocale();
        foreach ($users->find()->where(['id IN' => $recipients, 'active' => true])->all() as $user) {
            $email = (string)$user->get('email');
            if ($email === '') {
                continue;
            }
            $locale = (string)$user->get('locale');
            I18n::setLocale(Locales::isActive($locale) ? $locale : Locales::default());
            try {
                [$subject, $text] = $message($by);
                $type = CoursewareSearch::typeNames()[$review->source][0] ?? $review->source;
                (new Mailer('default'))
                    ->setTo($email)
                    ->setSubject($subject)
                    ->setEmailFormat('text')
                    ->deliver($text . "\n\n" . $type . "\n" . __('Open the review: {0}', $url) . "\n");
            } catch (Throwable $e) {
                Log::warning(sprintf('Review notice to %s not sent: %s', $user->get('id'), $e->getMessage()));
            } finally {
                I18n::setLocale($previous);
            }
        }
    }
}
