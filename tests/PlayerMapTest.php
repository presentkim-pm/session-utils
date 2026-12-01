<?php

declare(strict_types=1);

namespace kim\present\utils\session\tests;

use kim\present\utils\session\PlayerMap;
use pocketmine\event\HandlerListManager;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\Player;

final class PlayerMapTest extends SessionTestCase{

    public function testSetGetHasRemove() : void{
        $fake = $this->makePlugin();
        /** @var PlayerMap<string> $map */
        $map = new PlayerMap($fake->plugin);
        $alice = $this->makePlayer();
        $bob = $this->makePlayer();

        $map->set($alice, "a");
        self::assertSame("a", $map->get($alice));
        self::assertNull($map->get($bob));
        self::assertTrue($map->has($alice));
        self::assertFalse($map->has($bob));
        self::assertCount(1, $map);

        self::assertSame("a", $map->remove($alice));
        self::assertNull($map->remove($alice));
        self::assertCount(0, $map);
    }

    public function testHasSeesNullValues() : void{
        /** @var PlayerMap<?int> $map */
        $map = new PlayerMap($this->makePlugin()->plugin);
        $player = $this->makePlayer();
        $map->set($player, null);
        self::assertTrue($map->has($player));
        self::assertNull($map->getOrCreate($player, static fn() : int => 1));
    }

    public function testGetOrCreateCallsFactoryOnce() : void{
        /** @var PlayerMap<int> $map */
        $map = new PlayerMap($this->makePlugin()->plugin);
        $player = $this->makePlayer();
        $calls = 0;
        $factory = static function() use (&$calls) : int{
            return ++$calls;
        };
        self::assertSame(1, $map->getOrCreate($player, $factory));
        self::assertSame(1, $map->getOrCreate($player, $factory));
        self::assertSame(1, $calls);
    }

    public function testQuitRemovesOnlyThatPlayerAndCallsOnRemove() : void{
        $fake = $this->makePlugin();
        /** @var PlayerMap<string> $map */
        $map = new PlayerMap($fake->plugin);
        $removed = [];
        $map->onRemove(static function(Player $player, string $value) use (&$removed) : void{
            $removed[] = $value;
        });
        $alice = $this->makePlayer();
        $bob = $this->makePlayer();
        $map->set($alice, "a");
        $map->set($bob, "b");

        $fake->fire(new PlayerQuitEvent($alice, "bye", "quit"));

        self::assertFalse($map->has($alice));
        self::assertSame("b", $map->get($bob));
        self::assertSame(["a"], $removed);
    }

    public function testSetDoesNotCallOnRemove() : void{
        /** @var PlayerMap<string> $map */
        $map = new PlayerMap($this->makePlugin()->plugin);
        $called = false;
        $map->onRemove(static function() use (&$called) : void{
            $called = true;
        });
        $player = $this->makePlayer();
        $map->set($player, "a");
        $map->set($player, "b");
        self::assertFalse($called);
        self::assertSame("b", $map->get($player));
    }

    public function testIterationAndPlayers() : void{
        /** @var PlayerMap<int> $map */
        $map = new PlayerMap($this->makePlugin()->plugin);
        $alice = $this->makePlayer();
        $bob = $this->makePlayer();
        $map->set($alice, 1);
        $map->set($bob, 2);

        $seen = [];
        foreach($map as $player => $value){
            $seen[] = [$player, $value];
        }
        self::assertSame([[$alice, 1], [$bob, 2]], $seen);
        self::assertSame([$alice, $bob], $map->getPlayers());
    }

    public function testClearCallsOnRemoveForEveryEntry() : void{
        /** @var PlayerMap<int> $map */
        $map = new PlayerMap($this->makePlugin()->plugin);
        $removed = 0;
        $map->onRemove(static function() use (&$removed) : void{
            ++$removed;
        });
        $map->set($this->makePlayer(), 1);
        $map->set($this->makePlayer(), 2);
        $map->clear();
        self::assertCount(0, $map);
        self::assertSame(2, $removed);
        self::assertFalse($map->isClosed());
    }

    public function testPluginDisableClosesMapAndDetachesListeners() : void{
        $fake = $this->makePlugin();
        $other = $this->makePlugin();
        /** @var PlayerMap<int> $map */
        $map = new PlayerMap($fake->plugin);
        $player = $this->makePlayer();
        $map->set($player, 1);

        $other->disable();
        self::assertFalse($map->isClosed());

        $fake->disable();
        self::assertTrue($map->isClosed());
        self::assertCount(0, $map);

        $this->expectException(\LogicException::class);
        $map->set($player, 2);
    }

    public function testCloseUnregistersListeners() : void{
        $fake = $this->makePlugin();
        /** @var PlayerMap<int> $map */
        $map = new PlayerMap($fake->plugin);
        self::assertCount(2, $fake->registrations);
        $map->close();
        foreach($fake->registrations as $registration){
            $handlers = HandlerListManager::global()->getListFor($registration["event"])->getListenerList();
            self::assertNotContains($registration["listener"], $handlers);
        }
    }
}
