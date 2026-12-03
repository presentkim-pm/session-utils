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
namespace kim\present\utils\session;

use pocketmine\event\EventPriority;
use pocketmine\event\HandlerListManager;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\plugin\PluginDisableEvent;
use pocketmine\event\RegisteredListener;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

/**
 * A map of per-player values that empties itself.
 *
 * An entry is removed when its player quits, and the whole map is closed when the owning plugin is disabled,
 * so no `PlayerQuitEvent` listener or `onDisable()` cleanup is needed. Entries are keyed by the player's
 * runtime id, which is never reused, so a value can never leak to another player with the same name.
 *
 * Quit cleanup runs at {@link EventPriority::MONITOR}: the value is still available to every other
 * `PlayerQuitEvent` handler.
 *
 * ```php
 * private PlayerMap $lastEmotes;
 *
 * $this->lastEmotes = new PlayerMap($this);
 * $this->lastEmotes->set($player, $emoteId);
 * $emoteId = $this->lastEmotes->get($player);
 * ```
 *
 * @template T
 * @implements \IteratorAggregate<Player, T>
 */
final class PlayerMap implements \Countable, \IteratorAggregate{

    /** @var array<int, T> player runtime id => value */
    private array $values = [];

    /** @var array<int, Player> player runtime id => player */
    private array $players = [];

    /** @var (\Closure(Player, T): void)|null */
    private ?\Closure $onRemove = null;

    private bool $closed = false;

    private readonly PluginBase $plugin;

    /** @var list<RegisteredListener<*>> */
    private array $listeners = [];

    /**
     * Creates a map that is cleaned up on player quit and closed when the plugin is disabled.
     *
     * @param PluginBase $plugin The plugin that owns the map.
     */
    public function __construct(PluginBase $plugin){
        $this->plugin = $plugin;
        $pluginManager = $plugin->getServer()->getPluginManager();
        $this->listeners[] = $pluginManager->registerEvent(
            PlayerQuitEvent::class,
            function(PlayerQuitEvent $event) : void{
                $this->remove($event->getPlayer());
            },
            EventPriority::MONITOR,
            $plugin
        );
        $this->listeners[] = $pluginManager->registerEvent(
            PluginDisableEvent::class,
            function(PluginDisableEvent $event) use ($plugin) : void{
                if($event->getPlugin() === $plugin){
                    $this->close();
                }
            },
            EventPriority::MONITOR,
            $plugin
        );
    }

    /**
     * Sets a callback invoked for every entry that leaves the map: {@link remove()}, player quit,
     * {@link clear()} and {@link close()}. It is not invoked when {@link set()} replaces a value.
     *
     * An exception thrown by the callback is logged and does not stop the removal, so {@link clear()}
     * and {@link close()} always finish.
     *
     * @param \Closure(Player, T): void $callback
     *
     * @return $this
     */
    public function onRemove(\Closure $callback) : self{
        $this->onRemove = $callback;
        return $this;
    }

    /**
     * Returns the value of a player, or null if there is none.
     * Use {@link has()} when null is a valid value.
     *
     * @return T|null
     */
    public function get(Player $player) : mixed{
        return $this->values[$player->getId()] ?? null;
    }

    /**
     * Returns the value of a player, creating and storing it first if there is none.
     *
     * @param \Closure(Player): T $factory
     *
     * @return T
     *
     * @throws \LogicException If the map is closed and the player has no value.
     */
    public function getOrCreate(Player $player, \Closure $factory) : mixed{
        $id = $player->getId();
        if(array_key_exists($id, $this->values)){
            return $this->values[$id];
        }
        $value = $factory($player);
        $this->set($player, $value);
        return $value;
    }

    /**
     * Stores a value for a player, replacing the previous one.
     *
     * A player that is not connected any more is ignored (nothing is stored and no exception is thrown),
     * because no quit event would ever remove its entry.
     *
     * @param T $value
     *
     * @throws \LogicException If the map is closed (its plugin was disabled).
     */
    public function set(Player $player, mixed $value) : void{
        if($this->closed){
            throw new \LogicException("Cannot set a value: the player map is closed.");
        }
        if(!$player->isConnected()){
            return;
        }
        $id = $player->getId();
        $this->values[$id] = $value;
        $this->players[$id] = $player;
    }

    /** Returns whether the player has a value, even a null one. */
    public function has(Player $player) : bool{
        return array_key_exists($player->getId(), $this->values);
    }

    /**
     * Removes the value of a player and returns it, or null if there was none.
     *
     * @return T|null
     */
    public function remove(Player $player) : mixed{
        $id = $player->getId();
        if(!array_key_exists($id, $this->values)){
            return null;
        }
        $value = $this->values[$id];
        unset($this->values[$id], $this->players[$id]);
        if($this->onRemove !== null){
            try{
                ($this->onRemove)($player, $value);
            }catch(\Throwable $e){
                $logger = $this->plugin->getLogger();
                $logger->error("PlayerMap onRemove callback failed: " . $e->getMessage());
                $logger->logException($e);
            }
        }
        return $value;
    }

    /** Removes every entry. */
    public function clear() : void{
        foreach($this->players as $player){
            $this->remove($player);
        }
    }

    /**
     * Removes every entry and detaches the map from the event system.
     * Called automatically when the owning plugin is disabled. A closed map refuses new values.
     */
    public function close() : void{
        if($this->closed){
            return;
        }
        $this->closed = true;
        $this->clear();
        foreach($this->listeners as $listener){
            HandlerListManager::global()->unregisterAll($listener);
        }
        $this->listeners = [];
    }

    /** Returns whether {@link close()} has been called. */
    public function isClosed() : bool{
        return $this->closed;
    }

    /**
     * Returns the players that have a value.
     *
     * @return list<Player>
     */
    public function getPlayers() : array{
        return array_values($this->players);
    }

    public function count() : int{
        return count($this->values);
    }

    /**
     * Iterates a snapshot of the entries, so entries may be removed (or added) while iterating.
     * Entries removed before their turn are skipped; entries added meanwhile are not visited.
     *
     * @return \Generator<Player, T, mixed, void>
     */
    public function getIterator() : \Generator{
        foreach(array_keys($this->values) as $id){
            if(!array_key_exists($id, $this->values)){
                continue; // Removed while iterating.
            }
            yield $this->players[$id] => $this->values[$id];
        }
    }
}
