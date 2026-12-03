<?php

declare(strict_types=1);

namespace kim\present\utils\session\tests;

use kim\present\utils\session\SessionManager;
use kim\present\utils\session\SessionTerminateReasons;
use kim\present\utils\session\tests\Fixture\FailingStartSession;
use kim\present\utils\session\tests\Fixture\HandlerSession;
use kim\present\utils\session\tests\Fixture\InvalidHandlersSession;
use kim\present\utils\session\tests\Fixture\LifecycleRecordingSession;
use kim\present\utils\session\tests\Fixture\RecordingSession;
use kim\present\utils\session\tests\Fixture\StepOne;
use kim\present\utils\session\tests\Fixture\TerminateOnStartSession;
use PHPUnit\Framework\Attributes\CoversClass;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\plugin\PluginDisableEvent;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\chat\StandardChatFormatter;

#[CoversClass(SessionManager::class)]
final class SessionManagerTest extends SessionTestCase{

    private function chat(\pocketmine\player\Player $player) : PlayerChatEvent{
        return new PlayerChatEvent($player, "hi", [], new StandardChatFormatter());
    }

    public function testCreateGetRemove() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, RecordingSession::class);
        $player = $this->makePlayer();

        self::assertSame(RecordingSession::class, $manager->getSessionClass());
        self::assertNull($manager->getSession($player));

        $session = self::createSessionOf($manager, $player);
        self::assertInstanceOf(RecordingSession::class, $session);
        self::assertTrue($session->isActive());
        self::assertSame($player, $session->getPlayer());
        self::assertSame($session, $manager->getSession($player));
        self::assertSame($session, $manager->getSession($player->getId()));
        self::assertSame([$session], $manager->getAllSessions());

        // Creating again returns the existing session without restarting it.
        self::assertSame($session, $manager->createSession($player));
        self::assertSame(["start"], RecordingSession::$log);

        $manager->removeSession($player, SessionTerminateReasons::CANCELLED);
        self::assertFalse($session->isActive());
        self::assertNull($manager->getSession($player));
        self::assertSame([], $manager->getAllSessions());
        self::assertSame(["start", "onTerminate:cancelled"], RecordingSession::$log);

        // Removing again is silently ignored.
        $manager->removeSession($player);
        self::assertCount(2, RecordingSession::$log);
    }

    public function testGetOrCreateAndGetSessionOrThrow() : void{
        $manager = new SessionManager($this->makePlugin()->plugin, RecordingSession::class);
        $player = $this->makePlayer();

        try{
            $manager->getSessionOrThrow($player);
            self::fail("Expected exception");
        }catch(\RuntimeException $e){
            self::assertStringContainsString("Player1", $e->getMessage());
            self::assertStringContainsString(RecordingSession::class, $e->getMessage());
        }

        $session = $manager->getOrCreateSession($player);
        self::assertNotNull($session);
        self::assertSame($session, $manager->getOrCreateSession($player));
        self::assertSame($session, $manager->getSessionOrThrow($player));
        self::assertSame($session, $manager->getSessionOrThrow($player->getId()));
        self::assertSame(["start"], RecordingSession::$log);
    }

    public function testTerminateAll() : void{
        $manager = new SessionManager($this->makePlugin()->plugin, RecordingSession::class);
        $a = self::createSessionOf($manager, $this->makePlayer());
        $b = self::createSessionOf($manager, $this->makePlayer());

        self::assertSame(2, $manager->terminateAll(SessionTerminateReasons::MAINTENANCE));
        self::assertFalse($a->isActive());
        self::assertFalse($b->isActive());
        self::assertSame([], $manager->getAllSessions());
        self::assertSame(0, $manager->terminateAll());
    }

    public function testTerminateOrderIsConsistentAndCallbackRunsOnce() : void{
        foreach(["self", "manager"] as $path){
            RecordingSession::$log = [];
            $manager = new SessionManager($this->makePlugin()->plugin, RecordingSession::class);
            $manager->onSessionTerminated(function(RecordingSession $s, string $reason) : void{
                RecordingSession::$log[] = "callback:$reason";
            });
            $player = $this->makePlayer();
            $session = self::createSessionOf($manager, $player);

            if($path === "self"){
                $session->terminate(SessionTerminateReasons::TIMEOUT);
                $session->terminate(SessionTerminateReasons::TIMEOUT); // no-op
                $reason = "timeout";
            }else{
                $manager->removeSession($session, SessionTerminateReasons::CANCELLED);
                $session->terminate(); // no-op
                $reason = "cancelled";
            }

            self::assertSame(["start", "onTerminate:$reason", "callback:$reason"], RecordingSession::$log, $path);
            self::assertFalse($session->isActive());
            self::assertNull($manager->getSession($player));
        }
    }

    public function testOnTerminateFailureIsLoggedAndCallbackStillRuns() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, RecordingSession::class);
        $called = 0;
        $manager->onSessionTerminated(function() use (&$called) : void{
            ++$called;
        });
        $session = self::createSessionOf($manager, $this->makePlayer());
        $session->failOnTerminate = true;

        $manager->removeSession($session);

        self::assertSame(1, $called);
        self::assertFalse($session->isActive());
        self::assertCount(1, $fake->errors);
        // Used to crash with "Object could not be converted to string".
        self::assertStringContainsString(RecordingSession::class, $fake->errors[0]);
        self::assertStringContainsString("terminate boom", $fake->errors[0]);
        self::assertCount(1, $fake->exceptions);
    }

    public function testStaleSessionDoesNotRemoveNewerSession() : void{
        $manager = new SessionManager($this->makePlugin()->plugin, RecordingSession::class);
        $player = $this->makePlayer();
        $old = self::createSessionOf($manager, $player);
        $manager->removeSession($old);
        $new = self::createSessionOf($manager, $player);
        self::assertNotSame($old, $new);

        $manager->removeSession($old);
        $old->terminate();

        self::assertSame($new, $manager->getSession($player));
        self::assertTrue($new->isActive());
    }

    public function testStartFailure() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, FailingStartSession::class);
        $created = 0;
        $terminated = 0;
        $manager->onSessionCreated(function() use (&$created) : void{
            ++$created;
        });
        $manager->onSessionTerminated(function() use (&$terminated) : void{
            ++$terminated;
        });
        $player = $this->makePlayer();

        self::assertNull($manager->createSession($player));

        self::assertNull($manager->getSession($player));
        self::assertSame(["start", "onTerminate:" . SessionTerminateReasons::START_FAILED], FailingStartSession::$log);
        self::assertSame(0, $created);
        self::assertSame(0, $terminated);
        self::assertCount(1, $fake->errors);
        self::assertCount(1, $fake->exceptions);
        self::assertSame("start boom", $fake->exceptions[0]->getMessage());
    }

    public function testInstantiationFailureReturnsNull() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, RecordingSession::class);
        $player = $this->makePlayer();

        // Extra constructor arguments are rejected by Session::__construct only for unknown named parameters.
        self::assertNull($manager->createSession($player, unknown: 1));
        self::assertNull($manager->getSession($player));
        self::assertCount(1, $fake->errors);
    }

    public function testCallbacksAcceptSubclassTypedClosures() : void{
        $manager = new SessionManager($this->makePlugin()->plugin, RecordingSession::class);
        /** @var \ArrayObject<int, string> $seen */
        $seen = new \ArrayObject();
        $created = $manager->onSessionCreated(function(RecordingSession $s) use ($seen) : void{
            $seen[] = "created";
        });
        $terminated = $manager->onSessionTerminated(function(RecordingSession $s, string $reason) use ($seen) : void{
            $seen[] = "terminated:$reason";
        });
        self::assertSame([$manager, $manager], [$created, $terminated]);

        $manager->createSession($this->makePlayer());
        $manager->terminateAll(SessionTerminateReasons::COMPLETED);

        self::assertSame(["created", "terminated:completed"], $seen->getArrayCopy());
    }

    public function testEventsAreDispatchedOnlyToSessionsOfThePlayerAndAnnotatedMethods() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, RecordingSession::class);
        $withSession = $this->makePlayer();
        $without = $this->makePlayer();
        $session = self::createSessionOf($manager, $withSession);

        $fake->fire($this->chat($withSession));
        $fake->fire($this->chat($without));
        $fake->fire(new BlockBreakEvent($withSession, self::createStub(\pocketmine\block\Block::class), self::createStub(\pocketmine\item\Item::class), true, []));

        self::assertSame(["chat"], $session->events);
        self::assertNull($manager->getSession($without));
    }

    public function testQuitTerminatesSessionButTaskSessionsAreNotCreatedOnJoin() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, RecordingSession::class);
        $player = $this->makePlayer();
        $session = self::createSessionOf($manager, $player);

        $fake->fire(new PlayerQuitEvent($player, "bye", "quit"));

        self::assertFalse($session->isActive());
        self::assertSame(["start", "onTerminate:" . SessionTerminateReasons::PLAYER_QUIT], RecordingSession::$log);
        // Task sessions do not listen to PlayerJoinEvent.
        self::assertSame(0, $fake->countRegistrations(\pocketmine\event\player\PlayerJoinEvent::class));
    }

    public function testCloseTerminatesDetachesAndRefusesNewSessions() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, RecordingSession::class);
        $player = $this->makePlayer();
        $session = self::createSessionOf($manager, $player);

        $manager->close();
        $manager->close(); // idempotent

        self::assertTrue($manager->isClosed());
        self::assertFalse($session->isActive());
        self::assertSame(["start", "onTerminate:" . SessionTerminateReasons::PLUGIN_DISABLE], RecordingSession::$log);
        self::assertSame([], $manager->getAllSessions());

        // Detached from events.
        $fake->fire($this->chat($player));
        self::assertSame([], $session->events);

        $this->expectException(\LogicException::class);
        $manager->createSession($player);
    }

    public function testCloseWithCustomReason() : void{
        $manager = new SessionManager($this->makePlugin()->plugin, RecordingSession::class);
        $manager->createSession($this->makePlayer());
        $manager->close(SessionTerminateReasons::MAINTENANCE);
        self::assertSame(["start", "onTerminate:maintenance"], RecordingSession::$log);
    }

    public function testPluginDisableClosesManagerOfThatPluginOnly() : void{
        $first = $this->makePlugin();
        $second = $this->makePlugin();
        $m1 = new SessionManager($first->plugin, RecordingSession::class);
        $m2 = new SessionManager($second->plugin, RecordingSession::class);
        $s1 = self::createSessionOf($m1, $this->makePlayer());
        $s2 = self::createSessionOf($m2, $this->makePlayer());

        $first->disable();

        self::assertTrue($m1->isClosed());
        self::assertFalse($s1->isActive());
        self::assertFalse($m2->isClosed());
        self::assertTrue($s2->isActive());
    }

    public function testSharedEventKeyGetsSeparateListenersPerPlugin() : void{
        $first = $this->makePlugin();
        $second = $this->makePlugin();
        $m1 = new SessionManager($first->plugin, RecordingSession::class);
        $m2 = new SessionManager($second->plugin, RecordingSession::class);
        $p1 = $this->makePlayer();
        $p2 = $this->makePlayer();
        $s1 = self::createSessionOf($m1, $p1);
        $s2 = self::createSessionOf($m2, $p2);

        self::assertSame(1, $first->countRegistrations(PlayerChatEvent::class));
        self::assertSame(1, $second->countRegistrations(PlayerChatEvent::class));

        // Disabling the plugin that registered first must not break the other plugin's sessions.
        $first->disable();
        self::assertFalse($s1->isActive());
        $second->fire($this->chat($p2));
        self::assertSame(["chat"], $s2->events);

        // Two managers of the SAME plugin still share a single PMMP listener.
        $m3 = new SessionManager($second->plugin, RecordingSession::class);
        self::assertSame(1, $second->countRegistrations(PlayerChatEvent::class));
        $m3->close();
        $second->fire($this->chat($p2));
        self::assertSame(["chat", "chat"], $s2->events);
    }

    public function testClosingOneManagerKeepsSharedListenerOfSiblingAlive() : void{
        $fake = $this->makePlugin();
        $m1 = new SessionManager($fake->plugin, RecordingSession::class);
        $m2 = new SessionManager($fake->plugin, RecordingSession::class);
        $player = $this->makePlayer();
        $s2 = self::createSessionOf($m2, $player);

        $m1->close();
        $fake->fire($this->chat($player));

        self::assertSame(["chat"], $s2->events);
    }

    public function testRegistryIsEmptyAfterCloseAndResettable() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, RecordingSession::class);
        $manager->close();
        // Re-attaching after a close works from a clean registry state.
        $again = new SessionManager($fake->plugin, RecordingSession::class);
        self::assertSame(2, $fake->countRegistrations(PlayerChatEvent::class));
        $again->close();
    }

    public function testDisableEventOfAnotherPluginIsIgnored() : void{
        $fake = $this->makePlugin();
        $other = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, RecordingSession::class);

        (new PluginDisableEvent($other->plugin))->call();

        self::assertFalse($manager->isClosed());
    }

    public function testGetPluginAndRemoveSessionByRuntimeId() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, RecordingSession::class);
        $player = $this->makePlayer();
        $session = self::createSessionOf($manager, $player);

        self::assertSame($fake->plugin, $manager->getPlugin());

        $manager->removeSession($player->getId(), SessionTerminateReasons::TIMEOUT);

        self::assertFalse($session->isActive());
        self::assertNull($manager->getSession($player));
        self::assertSame(["start", "onTerminate:timeout"], RecordingSession::$log);
        $manager->removeSession($player->getId()); // unknown id: ignored
    }

    public function testDisconnectedPlayerGetsNoSession() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, RecordingSession::class);
        $created = 0;
        $manager->onSessionCreated(function() use (&$created) : void{
            ++$created;
        });
        $gone = $this->makePlayer(false);

        self::assertNull($manager->createSession($gone));
        self::assertNull($manager->getOrCreateSession($gone));

        self::assertSame([], $manager->getAllSessions());
        self::assertSame([], RecordingSession::$log);
        self::assertSame(0, $created);
        self::assertSame([], $fake->errors);
    }

    public function testSessionThatTerminatesInOnStartIsNotReportedAsCreated() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, TerminateOnStartSession::class);
        $events = [];
        $manager->onSessionCreated(function() use (&$events) : void{
            $events[] = "created";
        });
        $manager->onSessionTerminated(function(TerminateOnStartSession $s, string $reason) use (&$events) : void{
            $events[] = "terminated:$reason";
        });
        $player = $this->makePlayer();

        self::assertNull($manager->createSession($player));

        self::assertNull($manager->getSession($player));
        self::assertSame(["terminated:cancelled"], $events);
        self::assertSame(["start", "onTerminate:cancelled"], TerminateOnStartSession::$log);
        self::assertSame([], $fake->errors);
    }

    public function testCancelledEventsAreSkippedByDefault() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, HandlerSession::class);
        $player = $this->makePlayer();
        $session = self::createSessionOf($manager, $player);

        $fake->fire($this->chat($player));
        self::assertSame(["default", "cancelled"], $session->events);

        $session->events = [];
        $cancelled = $this->chat($player);
        $cancelled->cancel();
        $fake->fire($cancelled);
        self::assertSame(["cancelled"], $session->events);
    }

    public function testOnSessionCreatedIsInvokedForSessionsThatAlreadyExist() : void{
        $manager = new SessionManager($this->makePlugin()->plugin, RecordingSession::class);
        $first = self::createSessionOf($manager, $this->makePlayer());
        $second = self::createSessionOf($manager, $this->makePlayer());
        $ended = self::createSessionOf($manager, $this->makePlayer());
        $manager->removeSession($ended);

        /** @var \ArrayObject<int, RecordingSession> $seen */
        $seen = new \ArrayObject();
        $manager->onSessionCreated(function(RecordingSession $session) use ($seen) : void{
            $seen->append($session);
        });
        self::assertSame([$first, $second], $seen->getArrayCopy());

        $third = self::createSessionOf($manager, $this->makePlayer());
        self::assertSame([$first, $second, $third], $seen->getArrayCopy());
    }

    public function testOnSessionCreatedCoversPlayersOnlineWhenTheManagerIsConstructed() : void{
        $fake = $this->makePlugin();
        $online = $this->makePlayer();
        $fake->onlinePlayers = [$online];
        $manager = new SessionManager($fake->plugin, LifecycleRecordingSession::class);

        $count = 0;
        $manager->onSessionCreated(function() use (&$count) : void{
            ++$count;
        });

        self::assertSame(1, $count);
    }

    public function testCallbackFailureOnRetroactiveInvocationIsLogged() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, RecordingSession::class);
        self::createSessionOf($manager, $this->makePlayer());

        $manager->onSessionCreated(static function() : void{
            throw new \RuntimeException("created boom");
        });

        self::assertCount(1, $fake->errors);
        self::assertStringContainsString("created boom", $fake->errors[0]);
    }

    public function testConstructorRejectsInvalidSessionClasses() : void{
        $plugin = $this->makePlugin()->plugin;
        $reflection = new \ReflectionClass(SessionManager::class);

        $rejected = new \ArrayObject();
        foreach([\stdClass::class, "Nope\\Missing", StepOne::class] as $class){
            try{
                $reflection->newInstance($plugin, $class);
                self::fail("Expected exception for $class");
            }catch(\InvalidArgumentException){
                $rejected->append($class);
            }
        }
        self::assertCount(3, $rejected);
    }

    public function testHandlersWithInvalidSignaturesAreSkippedWithWarnings() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, InvalidHandlersSession::class);
        $player = $this->makePlayer();
        $session = self::createSessionOf($manager, $player);

        self::assertCount(3, $fake->warnings);
        $warnings = implode("\n", $fake->warnings);
        self::assertStringContainsString("onMismatch", $warnings);
        self::assertStringContainsString("onNoPlayer", $warnings);
        self::assertStringContainsString("onHidden", $warnings);

        // Only the valid handler is registered and dispatched (the others would throw a TypeError).
        $fake->fire($this->chat($player));
        self::assertSame(["chat"], $session->events);
        self::assertSame(1, $fake->countRegistrations(PluginDisableEvent::class)); // the manager's own listener
        self::assertSame(0, $fake->countRegistrations(BlockBreakEvent::class));
    }

    public function testSessionCannotStartAfterTermination() : void{
        $manager = new SessionManager($this->makePlugin()->plugin, RecordingSession::class);
        $session = self::createSessionOf($manager, $this->makePlayer());
        $session->terminate();

        try{
            $session->start();
            self::fail("Expected exception");
        }catch(\LogicException $e){
            self::assertStringContainsString(RecordingSession::class, $e->getMessage());
        }
        self::assertFalse($session->isActive());
        self::assertSame(["start", "onTerminate:manual"], RecordingSession::$log);
    }

    public function testTerminatingASessionTheManagerDoesNotHoldStillRunsTheCallbackOnce() : void{
        $manager = new SessionManager($this->makePlugin()->plugin, RecordingSession::class);
        $manager->onSessionTerminated(function(RecordingSession $s, string $reason) : void{
            RecordingSession::$log[] = "callback:$reason";
        });
        $player = $this->makePlayer();

        // Started by hand, so it never made it into the manager.
        $loose = new RecordingSession($manager, $player);
        $loose->start();
        $loose->terminate(SessionTerminateReasons::TIMEOUT);
        $loose->terminate(SessionTerminateReasons::TIMEOUT);

        self::assertFalse($loose->isActive());
        self::assertSame(["start", "onTerminate:timeout", "callback:timeout"], RecordingSession::$log);
    }

    public function testQuitIsHandledAtMonitorPriority() : void{
        $fake = $this->makePlugin();
        $manager = new SessionManager($fake->plugin, RecordingSession::class);
        $player = $this->makePlayer();
        self::createSessionOf($manager, $player);

        $fake->fire(new PlayerQuitEvent($player, "bye", "quit"));

        self::assertNull($manager->getSession($player));
        $quit = array_values(array_filter(
            $fake->registrations,
            static fn(array $r) : bool => $r["event"] === PlayerQuitEvent::class
        ));
        self::assertCount(1, $quit);
        self::assertSame(\pocketmine\event\EventPriority::MONITOR, $quit[0]["listener"]->getPriority());
    }
}
