<?php

/**
 *
 *  ____                           _   _  ___
 * |  _ \ _ __ ___  ___  ___ _ __ | |_| |/ (_)_ __ ___
 * | |_) | '__/ _ \/ __|/ _ \ '_ \| __| ' /| | '_ ` _ \
 * |  __/| | |  __/\__ \  __/ | | | |_| . \| | | | | | |
 * |_|   |_|  \___||___/\___|_| |_|\__|_|\_\_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the MIT License. see <https://opensource.org/licenses/MIT>.
 *
 * @author       PresentKim (debe3721@gmail.com)
 * @link         https://github.com/PresentKim
 * @license      https://opensource.org/licenses/MIT MIT License
 *
 *   (\ /)
 *  ( . .) ♥
 *  c(")(")
 *
 * @noinspection PhpUnused
 */

declare(strict_types=1);

namespace kim\present\utils\session\listener\dispatcher;

use pocketmine\event\Event;
use pocketmine\player\Player;

/**
 * Dispatches an event directly to a SessionManager method.
 *
 * Used for manager-level lifecycle handling such as PlayerJoinEvent and
 * PlayerQuitEvent, where the target is the manager itself rather than
 * a per-player session instance.
 *
 * The bound method is invoked with the fired event as its only argument.
 *
 * @internal
 */
final readonly class ManagerMethodDispatcher extends BaseSessionEventDispatcher{

    /**
     * @return object The manager itself, which is always the target.
     *
     * @internal Called by {@link SessionEventListener::onEvent()}.
     */
    public function resolveTarget(Player $player) : object{
        return $this->sessionManager;
    }

    /**
     * @param Event  $event  The event to dispatch.
     * @param object $target The manager resolved by {@link resolveTarget()}.
     *
     * @internal Called by {@link SessionEventListener::onEvent()}.
     */
    public function dispatch(Event $event, object $target) : void{
        // The method name is fixed by SessionManager itself (onPlayerJoin / onPlayerQuit).
        $this->sessionManager->{$this->methodName}($event); // @phpstan-ignore method.dynamicName
    }

}
