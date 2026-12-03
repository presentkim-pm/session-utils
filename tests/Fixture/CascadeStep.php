<?php

declare(strict_types=1);

namespace kim\present\utils\session\tests\Fixture;

use kim\present\utils\session\listener\attribute\SessionEventHandler;
use pocketmine\event\player\PlayerChatEvent;

/** A step that advances the sequence from an event handler, like the README tutorial pattern. */
abstract class CascadeStep extends StepSession{

    #[SessionEventHandler(PlayerChatEvent::class)]
    public function onChat(PlayerChatEvent $event) : void{
        StepSession::$log[] = static::class . ":chat";
        $this->next();
    }
}
