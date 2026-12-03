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

use pocketmine\player\Player;
use pocketmine\Server;

/**
 * A per-player cooldown measured in server ticks.
 *
 * It needs no listener: entries are keyed by the player's UUID, so a player who reconnects (and gets a new
 * runtime id) does not bypass a running cooldown, and expired entries are pruned as new ones are added, so
 * players that quit do not pile up. The cooldown is measured in server ticks, so it lasts longer than the
 * nominal time while the server lags.
 *
 * ```php
 * private Cooldown $useCooldown;
 *
 * $this->useCooldown = Cooldown::ticks(20);
 * if(!$this->useCooldown->try($player)){
 *     return; // still cooling down
 * }
 * ```
 */
final class Cooldown{

    /** Size from which expired entries are pruned when a new entry is added. Doubles as the map grows. */
    private const int MIN_PRUNE_SIZE = 32;

    /** @var array<string, int> player UUID => tick when the cooldown ends */
    private array $endTicks = [];

    private int $pruneSize = self::MIN_PRUNE_SIZE;

    /**
     * @param int             $duration Cooldown length in ticks.
     * @param \Closure(): int $clock    Returns the current tick.
     */
    private function __construct(
        private readonly int $duration,
        private readonly \Closure $clock
    ){}

    /**
     * Creates a cooldown of the given length in ticks.
     *
     * @param int                    $ticks Cooldown length in ticks (20 ticks = 1 second).
     * @param (\Closure(): int)|null $clock Returns the current tick. Defaults to the server tick.
     *
     * @throws \InvalidArgumentException If $ticks is negative.
     */
    public static function ticks(int $ticks, ?\Closure $clock = null) : self{
        if($ticks < 0){
            throw new \InvalidArgumentException("Cooldown length must not be negative, got $ticks");
        }
        return new self($ticks, $clock ?? static fn() : int => Server::getInstance()->getTick());
    }

    /**
     * Creates a cooldown of the given length in seconds, rounded up to whole ticks.
     *
     * @param float                  $seconds Cooldown length in seconds.
     * @param (\Closure(): int)|null $clock   Returns the current tick. Defaults to the server tick.
     *
     * @throws \InvalidArgumentException If $seconds is negative.
     */
    public static function seconds(float $seconds, ?\Closure $clock = null) : self{
        if($seconds < 0){
            throw new \InvalidArgumentException("Cooldown length must not be negative, got $seconds");
        }
        return self::ticks((int) ceil($seconds * Server::TARGET_TICKS_PER_SECOND), $clock);
    }

    /** Returns the cooldown length in ticks. */
    public function getDuration() : int{
        return $this->duration;
    }

    /**
     * Starts the cooldown and returns true if the player is ready, or returns false while it is still running.
     */
    public function try(Player $player) : bool{
        $now = ($this->clock)();
        $key = $player->getUniqueId()->toString();
        $endTick = $this->endTicks[$key] ?? null;
        if($endTick !== null && $endTick > $now){
            return false;
        }
        $this->begin($key, $now);
        return true;
    }

    /** Returns whether the player's cooldown is over (or was never started). */
    public function isReady(Player $player) : bool{
        return $this->getRemainingTicks($player) === 0;
    }

    /** Returns the ticks left until the player is ready, or 0 if ready. */
    public function getRemainingTicks(Player $player) : int{
        $endTick = $this->endTicks[$player->getUniqueId()->toString()] ?? null;
        if($endTick === null){
            return 0;
        }
        return max(0, $endTick - ($this->clock)());
    }

    /**
     * Returns the seconds left until the player is ready, or 0.0 if ready.
     * Based on the nominal tick rate ({@link Server::TARGET_TICKS_PER_SECOND}).
     */
    public function getRemainingSeconds(Player $player) : float{
        return $this->getRemainingTicks($player) / Server::TARGET_TICKS_PER_SECOND;
    }

    /** Starts (or restarts) the player's cooldown, whether or not it was running. */
    public function start(Player $player) : void{
        $this->begin($player->getUniqueId()->toString(), ($this->clock)());
    }

    /** Ends the player's cooldown so that the next {@link try()} succeeds. */
    public function remove(Player $player) : void{
        unset($this->endTicks[$player->getUniqueId()->toString()]);
    }

    /**
     * Ends the player's cooldown so that the next {@link try()} succeeds.
     *
     * @deprecated Use {@link remove()}, which matches {@link PlayerMap::remove()}.
     */
    public function reset(Player $player) : void{
        $this->remove($player);
    }

    /** Ends every cooldown. */
    public function clear() : void{
        $this->endTicks = [];
        $this->pruneSize = self::MIN_PRUNE_SIZE;
    }

    /** Starts a cooldown for a key at the given tick. */
    private function begin(string $key, int $now) : void{
        if(!isset($this->endTicks[$key]) && count($this->endTicks) >= $this->pruneSize){
            $this->prune($now);
        }
        $this->endTicks[$key] = $now + $this->duration;
    }

    /** Drops expired entries and adapts the next prune size to what is left. */
    private function prune(int $now) : void{
        $this->endTicks = array_filter($this->endTicks, static fn(int $endTick) : bool => $endTick > $now);
        $this->pruneSize = max(self::MIN_PRUNE_SIZE, count($this->endTicks) * 2);
    }
}
