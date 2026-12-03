<?php

declare(strict_types=1);

namespace kim\present\utils\session\tests\Fixture;

use kim\present\utils\session\listener\attribute\SessionEventHandler;
use kim\present\utils\session\Session;
use kim\present\utils\session\SessionManager;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\plugin\PluginDisableEvent;
use pocketmine\plugin\PluginBase;

/** Only onChat() is a valid handler; the others must be skipped with a warning. */
/** @extends Session<SessionManager<PluginBase, InvalidHandlersSession>> */
final class InvalidHandlersSession extends Session{

    /** @var list<string> */
    public array $events = [];

    protected function onStart() : void{}

    protected function onTerminate(string $reason) : void{}

    #[SessionEventHandler(PlayerChatEvent::class)]
    public function onChat(PlayerChatEvent $event) : void{
        $this->events[] = "chat";
    }

    /** The parameter type does not accept the attribute's event class. */
    #[SessionEventHandler(PlayerChatEvent::class)]
    public function onMismatch(BlockBreakEvent $event) : void{
        $this->events[] = "mismatch";
    }

    /** The event has neither getPlayer() nor getEntity(). */
    #[SessionEventHandler(PluginDisableEvent::class)]
    public function onNoPlayer(PluginDisableEvent $event) : void{
        $this->events[] = "no player";
    }

    /** Not public. */
    #[SessionEventHandler(PlayerChatEvent::class)]
    protected function onHidden(PlayerChatEvent $event) : void{
        $this->events[] = "hidden";
    }
}
