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

use kim\present\utils\session\listener\dispatcher\BaseSessionEventDispatcher;
use kim\present\utils\session\listener\dispatcher\ManagerMethodDispatcher;
use pocketmine\event\Cancellable;
use pocketmine\event\Event;
use pocketmine\event\RegisteredListener;

/**
 * PMMP event listener that routes events to registered session dispatchers.
 *
 * One instance is created per unique eventKey (eventClass + priority + handleCancelled)
 * and registered with PocketMine-MP exactly once via SessionEventListenerRegistry.
 * Multiple SessionManagers subscribing to the same eventKey share this single listener.
 *
 * When an event is fired, this listener:
 * 1. Extracts the player from the event
 * 2. Resolves the target of every registered dispatcher, before any handler runs
 * 3. Dispatches to the resolved targets in attachment order
 * 4. Stops remaining dispatchers if handleCancelled is false and the event
 *    was cancelled mid-dispatch by a preceding dispatcher
 *
 * Resolving first means a session created while the event is being dispatched (e.g. the next step
 * of a sequence, created by `next()`) does not receive the event that created it.
 *
 * @internal
 */
final class SessionEventListener{

    /**
     * Dispatchers attached to this listener, keyed by spl_object_id.
     * Each dispatcher corresponds to one #[SessionEventHandler] binding
     * from a Session subclass.
     *
     * @var array<int, BaseSessionEventDispatcher>
     */
    private array $eventDispatchers = [];

    /** @var RegisteredListener<*>|null */
    private ?RegisteredListener $registeredListener = null;

    /**
     * @param PlayerSource $playerSource How the player is extracted from the events of this listener.
     */
    public function __construct(private readonly PlayerSource $playerSource){}

    /**
     * Handles the PMMP event and dispatches it to relevant sessions.
     *
     * This method is called by PocketMine-MP's event system. Session targets are resolved
     * before the first handler runs, so a session created by another session's handler
     * during this dispatch does not receive the event. Only the manager's own join/quit
     * handling refreshes the targets of that manager. A resolved session that is no longer
     * active when its turn comes is skipped.
     *
     * If handleCancelled is false and the event becomes cancelled mid-dispatch
     * (e.g. by a preceding dispatcher's session handler), remaining dispatchers
     * are skipped entirely.
     *
     * @param Event $event The event dispatched by PocketMine-MP.
     */
    public function onEvent(Event $event) : void{
        $player = $this->playerSource->extract($event);
        if($player === null){
            // Event does not have an associated player, nothing to dispatch.
            return;
        }

        // Resolve session targets up front so that a session created by another
        // session's handler during this dispatch (e.g. SequenceSession::next())
        // does not receive the same event again.
        $targets = [];
        foreach($this->eventDispatchers as $key => $dispatcher){
            $targets[$key] = $dispatcher->resolveTarget($player);
        }

        $cancellable = $event instanceof Cancellable ? $event : null;
        foreach($this->eventDispatchers as $key => $dispatcher){
            $target = $targets[$key] ?? null;
            if($target === null){
                continue;
            }

            // Skip remaining dispatchers if the event was cancelled mid-dispatch
            // and this listener does not handle cancelled events.
            if($cancellable !== null && !$dispatcher->handleCancelled && $cancellable->isCancelled()){
                return;
            }

            $dispatcher->dispatch($event, $target);

            if($dispatcher instanceof ManagerMethodDispatcher){
                // The manager itself may have created or removed the player's session
                // (join / quit), so the later dispatchers of the same manager see it.
                foreach($this->eventDispatchers as $laterKey => $later){
                    if($later !== $dispatcher && $later->sessionManager === $dispatcher->sessionManager){
                        $targets[$laterKey] = $later->resolveTarget($player);
                    }
                }
            }
        }
    }

    /**
     * Attaches a dispatcher to this listener.
     *
     * Called by SessionEventListenerRegistry when a SessionManager subscribes
     * to an eventKey that already has a registered listener, avoiding duplicate
     * PMMP listener registration.
     *
     * @param BaseSessionEventDispatcher $binding The dispatcher to attach.
     */
    public function attachBinding(BaseSessionEventDispatcher $binding) : void{
        $this->eventDispatchers[spl_object_id($binding)] = $binding;
    }

    /**
     * Detaches a dispatcher from this listener.
     *
     * Called by SessionEventListenerRegistry when a SessionManager unsubscribes.
     * If no dispatchers remain after detachment, the caller is responsible for
     * unregistering this listener from PMMP.
     *
     * @param BaseSessionEventDispatcher $binding The dispatcher to detach.
     */
    public function detachBinding(BaseSessionEventDispatcher $binding) : void{
        unset($this->eventDispatchers[spl_object_id($binding)]);
    }

    /**
     * Returns whether this listener has any dispatchers attached.
     *
     * Used by SessionEventListenerRegistry to determine whether this listener
     * should be unregistered from PMMP after a detachment.
     */
    public function hasDispatchers() : bool{
        return $this->eventDispatchers !== [];
    }

    /** @param RegisteredListener<*> $registeredListener */
    public function setRegisteredListener(RegisteredListener $registeredListener) : void{
        $this->registeredListener = $registeredListener;
    }

    /** @return RegisteredListener<*>|null */
    public function getRegisteredListener() : ?RegisteredListener{
        return $this->registeredListener;
    }

}
