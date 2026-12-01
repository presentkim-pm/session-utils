<?php

declare(strict_types=1);

namespace kim\present\utils\session\tests;

use kim\present\utils\session\sequence\SessionSequence;
use kim\present\utils\session\SessionManager;
use kim\present\utils\session\SessionTerminateReasons;
use kim\present\utils\session\tests\Fixture\LifecycleStep;
use kim\present\utils\session\tests\Fixture\NotASequenceSession;
use kim\present\utils\session\tests\Fixture\StepOne;
use kim\present\utils\session\tests\Fixture\StepThree;
use kim\present\utils\session\tests\Fixture\StepTwo;
use PHPUnit\Framework\Attributes\CoversClass;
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
}
