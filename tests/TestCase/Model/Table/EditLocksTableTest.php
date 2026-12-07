<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Test\TestCase\SeededTestCase;
use Cake\Chronos\Chronos;

class EditLocksTableTest extends SeededTestCase
{
    private const ANA = '00000000-0000-4000-8000-00000000000a';
    private const BEN = '00000000-0000-4000-8000-00000000000b';

    public function testLockBlocksOthersUntilReleasedOrExpired(): void
    {
        /** @var \App\Model\Table\EditLocksTable $locks */
        $locks = $this->fetchTable('EditLocks');

        $this->assertNull($locks->acquire('Units', 1, self::ANA));
        $this->assertNull($locks->acquire('Units', 1, self::ANA), 'renewing your own lock');
        $held = $locks->acquire('Units', 1, self::BEN);
        $this->assertNotNull($held);
        $this->assertSame(self::ANA, $held->get('user_id'));
        $this->assertFalse($locks->canSave('Units', 1, self::BEN));
        $this->assertTrue($locks->canSave('Units', 1, self::ANA));

        $locks->release('Units', 1, self::ANA);
        $this->assertNull($locks->acquire('Units', 1, self::BEN));

        // Expiry: 15 minutes later the lock is free again.
        $now = Chronos::getTestNow();
        Chronos::setTestNow(Chronos::now()->addMinutes(16));
        try {
            $this->assertNull($locks->acquire('Units', 1, self::ANA));
        } finally {
            Chronos::setTestNow($now);
        }
    }
}
