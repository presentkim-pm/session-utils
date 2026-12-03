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

namespace kim\present\utils\session\listener;

use pocketmine\event\Event;
use pocketmine\player\Player;

/**
 * How the player of an event is obtained.
 *
 * The strategy is decided once per event class when a handler is registered, so that no
 * `method_exists()` call is needed for every fired event.
 *
 * @internal
 */
enum PlayerSource{

    /** The event has a `getPlayer()` method. */
    case PLAYER;

    /** The event has a `getEntity()` method (the entity is used when it is a player). */
    case ENTITY;

    /**
     * Returns the strategy for an event class, or null if the class has no player extraction.
     *
     * `getPlayer()` takes precedence over `getEntity()`.
     */
    public static function forEventClass(string $eventClass) : ?self{
        if(method_exists($eventClass, "getPlayer")){
            return self::PLAYER;
        }
        if(method_exists($eventClass, "getEntity")){
            return self::ENTITY;
        }
        return null;
    }

    /**
     * Extracts the player from an event of the class this strategy was decided for.
     *
     * @return Player|null The player, or null if the event has none (e.g. the entity is not a player).
     */
    public function extract(Event $event) : ?Player{
        $result = match($this){
            self::PLAYER => $event->getPlayer(), // @phpstan-ignore method.notFound
            self::ENTITY => $event->getEntity(), // @phpstan-ignore method.notFound
        };
        return $result instanceof Player ? $result : null;
    }

}
