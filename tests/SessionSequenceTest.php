<?php

declare(strict_types=1);

namespace kim\present\utils\session\tests;

use kim\present\utils\session\sequence\SessionSequence;
use kim\present\utils\session\SessionManager;
use kim\present\utils\session\SessionTerminateReasons;
use kim\present\utils\session\tests\Fixture\CascadeStepOne;
use kim\present\utils\session\tests\Fixture\CascadeStepThree;
use kim\present\utils\session\tests\Fixture\CascadeStepTwo;
use kim\present\utils\session\tests\Fixture\LifecycleStep;
use kim\present\utils\session\tests\Fixture\NotASequenceSession;
use kim\present\utils\session\tests\Fixture\StepOne;
use kim\present\utils\session\tests\Fixture\StepThree;
use kim\present\utils\session\tests\Fixture\StepTwo;
use PHPUnit\Framework\Attributes\CoversClass;
use kim\present\utils\session\tests\Fixture\StepSession;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\plugin\PluginDisableEvent;
use pocketmine\player\chat\StandardChatFormatter;
use pocketmine\player\Player;

#[CoversClass(SessionSequence::class)]
final class SessionSequenceTest extends SessionTestCase{

    private function sequence() : SessionSequence{
        return new SessionSequence($this->makePlugin()->plugin, StepOne::class, StepTwo::class, StepThree::class);
    }

    public function testProgressionAndOnComplete() : void{
        $seq = $this->sequence();
        /** @var \ArrayObject<int, Player> $completed */
        $completed = new \ArrayObject();
        self::assertSame($seq, $seq->onComplete(function(Player $p) use ($completed) : void{
            $completed[] = $p;
        }));
        $player = $this->makePlayer();

        self::assertNull($seq->getCurrentStep($player));
        $seq->start($player);
        self::assertSame(0, $seq->getCurrentStep($player));

        foreach([1, 2] as $expected){
            $this->currentSession($seq, $player)->advance();
            self::assertSame($expected, $seq->getCurrentStep($player));
        }
        self::assertSame([], $completed->getArrayCopy());

        $this->currentSession($seq, $player)->advance();
        self::assertNull($seq->getCurrentStep($player));
        self::assertSame([$player], $completed->getArrayCopy());
        self::assertSame([
            StepOne::class . ":start",
            StepOne::class . ":onTerminate:completed",
            StepTwo::class . ":start",
            StepTwo::class . ":onTerminate:completed",
            StepThree::class . ":start",
            StepThree::class . ":onTerminate:completed",
        ], StepOne::$log);
    }

    /** @return list<SessionManager<*, *>> */
    private function managersOf(SessionSequence $seq) : array{
        $managers = (new \ReflectionProperty($seq, "managers"))->getValue($seq);
        self::assertIsArray($managers);
        self::assertContainsOnlyInstancesOf(SessionManager::class, $managers);
        return array_values($managers);
    }

    private function currentSession(SessionSequence $seq, Player $player) : \kim\present\utils\session\tests\Fixture\StepSession{
        $index = $seq->getCurrentStep($player);
        self::assertNotNull($index);
        $session = $this->managersOf($seq)[$index]->getSession($player);
        self::assertInstanceOf(\kim\present\utils\session\tests\Fixture\StepSession::class, $session);
        return $session;
    }

    public function testOnCompleteMayBeSetAfterStart() : void{
        $seq = $this->sequence();
        $player = $this->makePlayer();
        $seq->start($player);
        $done = false;
        $seq->onComplete(function() use (&$done) : void{
            $done = true;
        });
        for($i = 0; $i < 3; ++$i){
            $this->currentSession($seq, $player)->advance();
        }
        self::assertTrue($done);
    }

    public function testStartFromIndexAndClass() : void{
        $seq = $this->sequence();
        $a = $this->makePlayer();
        $b = $this->makePlayer();

        $seq->startFrom($a, 2);
        $seq->startFrom($b, StepTwo::class);

        self::assertSame(2, $seq->getCurrentStep($a));
        self::assertSame(1, $seq->getCurrentStep($b));
    }

    public function testStartFromInvalidStep() : void{
        $seq = $this->sequence();
        $player = $this->makePlayer();

        /** @var list<int|class-string> $steps */
        $steps = [3, -1, "Nope\\Missing"];
        foreach($steps as $step){
            try{
                $seq->startFrom($player, $step);
                self::fail("Expected exception for " . var_export($step, true));
            }catch(\InvalidArgumentException){
            }
        }
        self::assertNull($seq->getCurrentStep($player));
    }

    public function testStartingAgainRestartsInsteadOfDuplicating() : void{
        $seq = $this->sequence();
        $player = $this->makePlayer();

        $seq->startFrom($player, 1);
        $seq->start($player);

        self::assertSame(0, $seq->getCurrentStep($player));
        self::assertSame([
            StepTwo::class . ":start",
            StepTwo::class . ":onTerminate:" . SessionTerminateReasons::RESTART,
            StepOne::class . ":start",
        ], StepOne::$log);

        $seq->startFrom($player, StepThree::class);
        self::assertSame(2, $seq->getCurrentStep($player));
        $active = 0;
        foreach($this->managersOf($seq) as $manager){
            $active += count($manager->getAllSessions());
        }
        self::assertSame(1, $active);

        // Starting the step the player is already in keeps the running session.
        $before = $this->currentSession($seq, $player);
        $seq->startFrom($player, 2);
        self::assertSame($before, $this->currentSession($seq, $player));
    }

    public function testStaleSessionCannotAdvanceTheSequence() : void{
        $seq = $this->sequence();
        $player = $this->makePlayer();
        $seq->start($player);
        $stale = $this->currentSession($seq, $player);

        $seq->startFrom($player, 2);
        $stale->advance(); // inactive: ignored

        self::assertSame(2, $seq->getCurrentStep($player));
    }

    public function testTerminateAllAndClose() : void{
        $seq = $this->sequence();
        $a = $this->makePlayer();
        $b = $this->makePlayer();
        $seq->start($a);
        $seq->startFrom($b, 1);

        $seq->terminateAll();
        self::assertNull($seq->getCurrentStep($a));
        self::assertNull($seq->getCurrentStep($b));

        $seq->start($a);
        $seq->close();
        self::assertNull($seq->getCurrentStep($a));

        $this->expectException(\LogicException::class);
        $seq->start($a);
    }

    public function testGetSessionClassAt() : void{
        $seq = $this->sequence();
        self::assertSame(StepOne::class, $seq->getSessionClassAt(0));
        self::assertSame(StepThree::class, $seq->getSessionClassAt(2));
        self::assertNull($seq->getSessionClassAt(3));
    }

    public function testConstructorValidation() : void{
        $plugin = $this->makePlugin()->plugin;

        $cases = [
            "empty" => [],
            "not a sequence session" => [StepOne::class, NotASequenceSession::class],
            "lifecycle" => [LifecycleStep::class],
            "unknown class" => ["Nope\\Missing"],
        ];
        $thrown = 0;
        foreach($cases as $name => $classes){
            try{
                new SessionSequence($plugin, ...$classes);
                self::fail("Expected exception: $name");
            }catch(\InvalidArgumentException){
                ++$thrown;
            }
        }
        self::assertSame(count($cases), $thrown);
    }

    public function testStartAndStartFromReturnTheCreatedSession() : void{
        $seq = $this->sequence();
        $a = $this->makePlayer();
        $b = $this->makePlayer();

        $first = $seq->start($a);
        $third = $seq->startFrom($b, StepThree::class);

        self::assertInstanceOf(StepOne::class, $first);
        self::assertSame($a, $first->getPlayer());
        self::assertTrue($first->isActive());
        self::assertInstanceOf(StepThree::class, $third);
        self::assertSame($first, $seq->start($a)); // already running: the same session
    }

    public function testStartReturnsNullOnFailure() : void{
        $seq = $this->sequence();
        $gone = $this->makePlayer(false);

        self::assertNull($seq->start($gone));
        self::assertNull($seq->startFrom($gone, 1));
        self::assertNull($seq->getCurrentStep($gone));
    }

    public function testTerminateAllReturnsTheCount() : void{
        $seq = $this->sequence();
        $seq->start($this->makePlayer());
        $seq->startFrom($this->makePlayer(), 1);
        $seq->startFrom($this->makePlayer(), 2);

        self::assertSame(3, $seq->terminateAll());
        self::assertSame(0, $seq->terminateAll());
    }

    public function testAnEventDoesNotCascadeThroughTheSteps() : void{
        $fake = $this->makePlugin();
        $seq = new SessionSequence($fake->plugin, CascadeStepOne::class, CascadeStepTwo::class, CascadeStepThree::class);
        $player = $this->makePlayer();
        $seq->start($player);

        $fake->fire(new PlayerChatEvent($player, "hi", [], new StandardChatFormatter()));

        // Step one advanced the sequence; the session it created must not get the same event.
        self::assertSame(1, $seq->getCurrentStep($player));
        self::assertSame([
            CascadeStepOne::class . ":start",
            CascadeStepOne::class . ":chat",
            CascadeStepOne::class . ":onTerminate:completed",
            CascadeStepTwo::class . ":start",
        ], StepSession::$log);

        $fake->fire(new PlayerChatEvent($player, "again", [], new StandardChatFormatter()));
        self::assertSame(2, $seq->getCurrentStep($player));
    }

    public function testFailedValidationCreatesNoManager() : void{
        $fake = $this->makePlugin();

        try{
            (new \ReflectionClass(SessionSequence::class))->newInstance($fake->plugin, StepOne::class, StepTwo::class, NotASequenceSession::class);
            self::fail("Expected exception");
        }catch(\InvalidArgumentException){
        }

        // Each manager registers a PluginDisableEvent listener; none may have been created.
        self::assertSame(0, $fake->countRegistrations(PluginDisableEvent::class));
        self::assertSame([], $fake->registrations);
    }

    public function testSequenceSessionsCannotBeManagedByAPlainManager() : void{
        $reflection = new \ReflectionClass(SessionManager::class);

        $this->expectException(\InvalidArgumentException::class);
        $reflection->newInstance($this->makePlugin()->plugin, StepOne::class);
    }
}
