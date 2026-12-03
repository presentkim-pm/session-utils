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

/**
 * Base implementation shared by all session types.
 *
 * @template TManager of SessionManager
 */
abstract class Session{
    /** Whether this session has started and not terminated yet. */
    private bool $active = false;

    /** Whether this session was terminated. A terminated session can never start again. */
    private bool $terminated = false;

    public function __construct(
        /** @phpstan-var TManager $sessionManager */
        protected readonly SessionManager $sessionManager,
        protected readonly Player $player
    ){}

    /** Returns the player this session belongs to. */
    final public function getPlayer() : Player{
        return $this->player;
    }

    /** Returns whether this session has started and has not been terminated yet. */
    final public function isActive() : bool{
        return $this->active;
    }

    /**
     * Starts this session and calls {@link onStart()}. Calling it on an already started session is a no-op.
     *
     * Sessions are started by their {@link SessionManager}; plugin code does not call this method.
     *
     * @throws \LogicException If this session was already terminated.
     *
     * @internal Called by {@link SessionManager::createSession()}.
     */
    final public function start() : void{
        if($this->terminated){
            throw new \LogicException("Cannot start a session that was already terminated: " . static::class);
        }
        if($this->active){
            return;
        }

        $this->active = true;
        $this->onStart();
    }

    /**
     * Terminates this session. Calling it on a session that is not active is a no-op.
     *
     * The termination always runs in the same order: {@link onTerminate()} first, then the
     * manager's onSessionTerminated callback, each exactly once. This also holds for a session
     * that its manager does not hold (e.g. a stale one).
     */
    final public function terminate(string $reason = SessionTerminateReasons::MANUAL) : void{
        if(!$this->active){
            return;
        }

        $this->sessionManager->removeSession($this, $reason);

        // The manager did not hold this session (e.g. it was replaced). Finish it here.
        if($this->isActive()){
            $this->sessionManager->completeTermination($this, $reason);
        }
    }

    /**
     * Marks this session as terminated and calls {@link onTerminate()}. Does nothing if it is not active.
     *
     * @internal Called by {@link SessionManager}; use {@link terminate()} instead.
     */
    final public function finalizeTermination(string $reason) : void{
        if(!$this->active){
            return;
        }

        $this->active = false;
        $this->terminated = true;
        $this->onTerminate($reason);
    }

    /** Called once when the session starts. An exception terminates the session with START_FAILED. */
    abstract protected function onStart() : void;

    /** Called once when the session terminates, with the reason it was terminated for. */
    abstract protected function onTerminate(string $reason) : void;
}
