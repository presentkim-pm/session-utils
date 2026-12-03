<?php

declare(strict_types=1);

namespace kim\present\utils\session\tests;

use kim\present\utils\session\Cooldown;
use Ramsey\Uuid\Uuid;

final class CooldownTest extends SessionTestCase{

    private int $tick = 100;

    private function cooldown(int $ticks) : Cooldown{
        return Cooldown::ticks($ticks, fn() : int => $this->tick);
    }

    public function testTryStartsCooldownAndBlocksUntilItEnds() : void{
        $cooldown = $this->cooldown(20);
        $player = $this->makePlayer();

        self::assertTrue($cooldown->isReady($player));
        self::assertTrue($cooldown->try($player));
        self::assertFalse($cooldown->try($player));
        self::assertSame(20, $cooldown->getRemainingTicks($player));

        $this->tick += 19;
        self::assertFalse($cooldown->try($player));
        self::assertSame(1, $cooldown->getRemainingTicks($player));

        $this->tick += 1;
        self::assertTrue($cooldown->try($player));
    }

    public function testPlayersAreIndependent() : void{
        $cooldown = $this->cooldown(10);
        $alice = $this->makePlayer();
        $bob = $this->makePlayer();
        self::assertTrue($cooldown->try($alice));
        self::assertTrue($cooldown->try($bob));
        self::assertFalse($cooldown->try($alice));
    }

    public function testRemoveAndClear() : void{
        $cooldown = $this->cooldown(10);
        $alice = $this->makePlayer();
        $bob = $this->makePlayer();
        $cooldown->start($alice);
        $cooldown->start($bob);

        $cooldown->remove($alice);
        self::assertTrue($cooldown->isReady($alice));
        self::assertFalse($cooldown->isReady($bob));

        $cooldown->clear();
        self::assertTrue($cooldown->isReady($bob));
    }

    public function testResetIsADeprecatedAliasOfRemove() : void{
        $cooldown = $this->cooldown(10);
        $player = $this->makePlayer();
        $cooldown->start($player);

        $cooldown->reset($player);

        self::assertTrue($cooldown->isReady($player));
    }

    public function testCooldownSurvivesReconnect() : void{
        $cooldown = $this->cooldown(20);
        $uuid = Uuid::uuid4();
        $before = $this->makePlayer(true, $uuid);
        self::assertTrue($cooldown->try($before));

        // Same identity, new runtime id.
        $after = $this->makePlayer(true, $uuid);
        self::assertNotSame($before->getId(), $after->getId());
        self::assertFalse($cooldown->try($after));
        self::assertSame(20, $cooldown->getRemainingTicks($after));

        // Another player is not affected.
        self::assertTrue($cooldown->try($this->makePlayer()));
    }

    public function testGetRemainingSeconds() : void{
        $cooldown = $this->cooldown(30);
        $player = $this->makePlayer();
        self::assertSame(0.0, $cooldown->getRemainingSeconds($player));

        $cooldown->start($player);
        self::assertSame(1.5, $cooldown->getRemainingSeconds($player));

        $this->tick += 20;
        self::assertSame(0.5, $cooldown->getRemainingSeconds($player));

        $this->tick += 10;
        self::assertSame(0.0, $cooldown->getRemainingSeconds($player));
    }

    public function testTryReadsTheClockOnce() : void{
        $reads = new \ArrayObject();
        $cooldown = Cooldown::ticks(10, static function() use ($reads) : int{
            $reads->append(true);
            return 0;
        });
        $player = $this->makePlayer();

        $cooldown->try($player);
        self::assertCount(1, $reads);
        $cooldown->try($player);
        self::assertCount(2, $reads);
    }

    public function testStartRestartsRunningCooldown() : void{
        $cooldown = $this->cooldown(10);
        $player = $this->makePlayer();
        $cooldown->start($player);
        $this->tick += 5;
        $cooldown->start($player);
        self::assertSame(10, $cooldown->getRemainingTicks($player));
    }

    public function testZeroLengthIsAlwaysReady() : void{
        $cooldown = $this->cooldown(0);
        $player = $this->makePlayer();
        self::assertTrue($cooldown->try($player));
        self::assertTrue($cooldown->try($player));
    }

    public function testExpiredEntriesArePruned() : void{
        $cooldown = $this->cooldown(1);
        for($i = 0; $i < 40; ++$i){
            $cooldown->start($this->makePlayer());
        }
        $this->tick += 5;
        $last = $this->makePlayer();
        for($i = 0; $i < 40; ++$i){
            $cooldown->start($this->makePlayer());
        }
        $cooldown->start($last);

        $size = count((array) (new \ReflectionProperty(Cooldown::class, "endTicks"))->getValue($cooldown));
        self::assertLessThan(81, $size);
        self::assertFalse($cooldown->isReady($last));
    }

    public function testSecondsRoundUpToTicks() : void{
        self::assertSame(11, Cooldown::seconds(0.51, fn() : int => 0)->getDuration());
        self::assertSame(20, Cooldown::seconds(1, fn() : int => 0)->getDuration());
    }

    public function testNegativeLengthIsRejected() : void{
        $this->expectException(\InvalidArgumentException::class);
        Cooldown::ticks(-1);
    }
}
