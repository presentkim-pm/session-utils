# Changelog

## 3.0.0 (2026-12-03)

### ⚠️ Breaking changes
- `#[SessionEventHandler]`: `handleCancelled` now defaults to `false`, like PocketMine-MP. Handlers no longer receive
  events that another plugin cancelled; pass `handleCancelled: true` to keep the old behavior.
- `SessionTerminateReasons` is a `final` class (it was an interface) and can no longer be implemented. The constants are
  unchanged.
- `Cooldown` is keyed by the player's UUID instead of the runtime id, so a cooldown survives a reconnect.
  `Cooldown::reset()` is deprecated in favor of `remove()`, which matches `PlayerMap::remove()`.
- The `protected` properties of `SessionManager` (`$plugin`, `$sessionClass`, `$sessions`, `$eventBindingList`) are
  `private`. Use `getPlugin()` and `getSessionClass()`.
- `SequenceSessionManager` is `final` (and `@internal`).
- `Session::start()` is `@internal`: the manager starts sessions. It throws `LogicException` on a session that was
  already terminated, so a terminated session can no longer be revived.
- `onSessionCreated()` is also called, at once, for every session that already exists. Callbacks registered after the
  manager was constructed now see the players who were online before.
- Quit handling of `SessionManager` runs at `MONITOR` priority (it was `HIGHEST`), like `PlayerMap`, so other quit
  handlers still find the session.
- Constructors validate their input and throw `InvalidArgumentException`: `SessionManager` for a class that is not a
  `Session`, or a `SequenceSession` that is not managed by a `SessionSequence`; `SessionSequence` for classes that are
  not `SequenceSession`s (before any step manager is created); `Cooldown::ticks()` / `seconds()` for a negative value.
- A player who is not connected gets no session: `createSession()` returns `null`, and `PlayerMap::set()` ignores them.
- `SessionSequence::start()` and `startFrom()` return `?SequenceSession` (they returned `void`), and
  `SessionSequence::terminateAll()` returns the number of terminated sessions (`int`, it returned `void`).
- `createSession()` returns `null`, without calling `onSessionCreated`, for a session that ended during its own
  `onStart()` (for example by calling `terminate()`).

### ✨ Features
- `SessionManager::getPlugin()`: the owning plugin, typed through the new `TPlugin` template
  (`SessionManager<TPlugin, TSession>`).
- `SessionManager::removeSession()` also accepts a player runtime id (`Session|Player|int`).
- `Cooldown::getRemainingSeconds()`, and `Cooldown::remove()` as the new name of `reset()`.
- Handler registration warns in the plugin log about a handler that is not `public`, whose parameter type does not
  accept the attribute's event class, or whose event class has no player (`getPlayer()` / `getEntity()`). Such
  handlers are skipped instead of failing later.

### 🔄 Changes
- A handler is called for the session of the event's player: `getPlayer()`, else `getEntity()` when it is a `Player`
  (so `EntityDamageByEntityEvent` goes to the victim's session). How the player is read is decided once per event
  class instead of for every event.
- `getAllSessions()` is documented and typed as `list<TSession>`.
- `getSessionOrThrow()` names the session class in its exception message.
- `Cooldown::try()` reads the tick once.
- `SessionEventListener`, the dispatchers, `PlayerSource` and the manager's `completeTermination()` are marked
  `@internal`.
- README: installation (shading into the plugin `.phar`), session owner and `handleCancelled` rules, single-slot
  callbacks, generics in the examples, `Cooldown` and `PlayerMap` details, a troubleshooting checklist, and a
  fixed `WorldEditSession` example that resets its state instead of terminating itself. The Korean README is
  translated throughout and kept in sync.

### 🐛 Fixes
- A sequence no longer cascades through several steps on one event: the next step, created by `next()` inside a
  handler, does not receive the event that created it. Session targets are resolved before the first handler runs.
- A session that terminates itself in `onStart()` no longer triggers `onSessionCreated` after its termination
  callbacks, and `createSession()` no longer returns that inactive session.
- A player who disconnected during join or start no longer leaves a session behind that is never removed.
- `onSessionCreated()` is no longer missed for players who were online when the manager was constructed.
- `PlayerMap` iteration no longer raises an undefined-key warning (an `ErrorException`) when another entry is removed
  meanwhile.
- An exception thrown by `PlayerMap::onRemove()` is logged and no longer aborts `clear()` or `close()`.
- A `SessionSequence` whose constructor fails no longer leaks the managers of the earlier steps.
- A manager that is closed while an event is dispatched no longer throws `LogicException` from the join dispatcher.
- The `START_FAILED` description now matches the real order: `onTerminate()` runs with it after the failed start.

## 2.1.0 (2026-12-01)

### ✨ Features
- `PlayerMap<T>`: a per-player value map that removes a player's entry on quit (at `MONITOR`, after every other
  quit handler) and closes itself when the plugin is disabled. `onRemove()` runs for every entry that leaves the map.
- `Cooldown`: a per-player cooldown in ticks (`Cooldown::ticks(20)`, `Cooldown::seconds(1.5)`) with `try()`,
  `isReady()`, `getRemainingTicks()`, `start()`, `reset()` and `clear()`. It needs no listener and prunes expired
  entries by itself.

### 🔄 Changes
- PHPStan level 9 with strict rules runs in CI (`composer analyse`). Generic types are now declared on
  `RegisteredListener` and `SessionManager` uses; `onSessionCreated()` / `onSessionTerminated()` are typed to return `$this`.

## 2.0.0 (2026-11-27)

The Poggit virion version for the original [pmmp/PocketMine-MP](https://github.com/pmmp/PocketMine-MP) 5.x is kept on the
[`legacy/pmmp-5.44`](https://github.com/presentkim-pm/session-utils/tree/legacy/pmmp-5.44) branch.

### ⚠️ Breaking changes
- Targets [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) and **PHP 8.4+**.
- Distributed with Composer: the Poggit virion files (`.poggit.yml`, `virion.yml`) are removed.
- A closed `SessionManager` throws `LogicException` from `createSession()` and `getOrCreateSession()`.
- Termination order is now consistent: `Session::onTerminate()` runs first, then the `onSessionTerminated` callback,
  each exactly once.
- A session whose start fails is terminated with `START_FAILED`, the error is logged and `createSession()` returns `null`.
  `onSessionCreated` is not called for it.
- `SessionSequence::start()` and `startFrom()` terminate the player's session in any other step with `RESTART`.
- `SequenceSession::next()` does nothing when the session is no longer active.

### ✨ Features
- `SessionManager::close()` / `isClosed()`: terminates every session and detaches all listeners.
- The manager closes itself when its owning plugin is disabled, so the manual
  `terminateAll(SessionTerminateReasons::PLUGIN_DISABLE)` in `onDisable()` is no longer necessary.
- Lifecycle sessions are also created for the players already online when the manager is constructed
  (late enable, reload).
- `SessionSequence::getCurrentStep(Player $player)`: the 0-based index of the player's current step, or `null`.
- `SessionSequence::close()`: closes the manager of every step. It also happens when the plugin is disabled.
- `onSessionCreated` / `onSessionTerminated` callbacks may type their session parameter with the concrete session class.
- Event listeners are registered per plugin, so a single Composer copy of the library can be shared by several plugins:
  disabling one plugin no longer silences the sessions of the others.

### 🐛 Fixes
- Removing a stale `Session` object (one that was already replaced by a newer session of the same player) is now a no-op
  and no longer removes the current session.
- An error while logging a failure in `removeSession()` no longer crashes.

### 🧪 Tests
- PHPUnit tests (32 tests) against the real `axolotl-pm/pocketmine-mp` code, and GitHub Actions CI on PHP 8.4 / 8.5.


## 1.1.0 (2026-03-21)

### ✨ Features
- `SessionSequence`: ordered progression of `SequenceSession` subclasses for one player, with `start()`,
  `startFrom()` (0-based index or class-string), `onComplete()` and `terminateAll()`.
- `SequenceSession`: base class for steps of a sequence, with `next()` to advance to the next step or invoke the
  `onComplete` callback on the last one.
- `SequenceSessionManager`: internal `SessionManager` subclass that chains steps with `setNext()`, `setOnExhausted()`
  and `progressNext()`.
- `SessionManager::getSessionOrThrow()`: the active session, or `RuntimeException` if none exists.
- `SessionManager::getOrCreateSession()`: the active session, or a newly created one.
- `SessionManager::onSessionCreated()` / `onSessionTerminated()`: callbacks after a session is created and started /
  terminated and removed.
- `ManagerMethodDispatcher`: dispatcher that invokes a method on a `SessionManager`, used for join/quit handling.

### 🔄 Changes
- The `Session` interface and `AbstractSession` class are merged into one abstract `Session` class.
  The session holds its `SessionManager`, so `terminate()` can remove itself without outside access to the manager.
- `SessionEventDispatcher` is renamed to `BaseSessionEventDispatcher` (abstract); the method dispatch logic moved to
  `SessionMethodDispatcher`.
- Join/quit handling goes through `SessionEventListenerRegistry` via `ManagerMethodDispatcher`, so several managers
  no longer register duplicate PMMP listeners for the same event.
- `SessionManager` construction is split into `collectSessionLifecycleBindings()` and `collectSessionEventBindings()`.

### 🐛 Fixes
- `SessionManager::removeSession()` could remove a session twice when `Session::terminate()` called back into it.
  Sessions are now unregistered before `terminate()` is invoked.


## 1.0.0

- Initial release.
