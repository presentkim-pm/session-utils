<?php

declare(strict_types=1);

namespace kim\present\utils\session\tests;

use kim\present\utils\session\listener\SessionEventListenerRegistry;
use kim\present\utils\session\Session;
use kim\present\utils\session\SessionManager;
use kim\present\utils\session\tests\Fixture\FailingStartSession;
use kim\present\utils\session\tests\Fixture\FakePlugin;
use kim\present\utils\session\tests\Fixture\LifecycleRecordingSession;
use kim\present\utils\session\tests\Fixture\RecordingSession;
use kim\present\utils\session\tests\Fixture\StepSession;
use kim\present\utils\session\tests\Fixture\TerminateOnStartSession;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use pocketmine\entity\Entity;
use pocketmine\event\HandlerListManager;
use pocketmine\player\Player;

abstract class SessionTestCase extends TestCase{

    private int $nextPlayerId = 1;

    protected function setUp() : void{
        $this->resetState();
    }

    protected function tearDown() : void{
        $this->resetState();
    }

    private function resetState() : void{
        HandlerListManager::global()->unregisterAll();
        SessionEventListenerRegistry::reset();
        RecordingSession::$log = [];
        FailingStartSession::$log = [];
        LifecycleRecordingSession::$log = [];
        StepSession::$log = [];
        TerminateOnStartSession::$log = [];
    }

    protected function makePlugin() : FakePlugin{
        return new FakePlugin(static fn(string $class) => self::createStub($class));
    }

    /**
     * Creates a fake player with a fresh runtime id.
     *
     * @param bool               $online    Whether the player is online and connected.
     * @param UuidInterface|null $uuid      The player's UUID (random by default). Pass the same UUID to
     *                                      fake a reconnect: a new runtime id with the same identity.
     */
    protected function makePlayer(bool $online = true, ?UuidInterface $uuid = null) : Player{
        $player = self::createStub(Player::class);
        $id = $this->nextPlayerId++;
        $player->method("getId")->willReturn($id);
        $player->method("getName")->willReturn("Player$id");
        $player->method("isOnline")->willReturn($online);
        $player->method("isConnected")->willReturn($online);
        $player->method("getUniqueId")->willReturn($uuid ?? Uuid::uuid4());

        // Player::__destruct() needs these; without them the garbage collector crashes PHP at shutdown.
        (new \ReflectionProperty(Player::class, "logger"))->setValue($player, self::createStub(\Logger::class));
        (new \ReflectionProperty(Entity::class, "closed"))->setValue($player, true);
        return $player;
    }

    /**
     * Creates a session that is expected to start.
     *
     * @template TSession of Session
     *
     * @param SessionManager<*, TSession> $manager
     *
     * @return TSession
     */
    protected static function createSessionOf(SessionManager $manager, Player $player) : Session{
        $session = $manager->createSession($player);
        self::assertNotNull($session);
        return $session;
    }
}
