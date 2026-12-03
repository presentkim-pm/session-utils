<?php

declare(strict_types=1);

namespace kim\present\utils\session\tests\Fixture;

use kim\present\utils\session\listener\attribute\SessionEventHandler;
use kim\present\utils\session\Session;
use kim\present\utils\session\SessionManager;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\plugin\PluginBase;

/** Has one handler with the default handleCancelled and one that opts in to cancelled events. */
/** @extends Session<SessionManager<PluginBase, HandlerSession>> */
final class HandlerSession extends Session{

    /** @var list<string> */
    public array $events = [];

    protected function onStart() : void{}

    protected function onTerminate(string $reason) : void{}

    #[SessionEventHandler(PlayerChatEvent::class)]
    public function onChat(PlayerChatEvent $event) : void{
        $this->events[] = "default";
    }

    #[SessionEventHandler(PlayerChatEvent::class, handleCancelled: true)]
    public function onChatCancelled(PlayerChatEvent $event) : void{
        $this->events[] = "cancelled";
    }
}
