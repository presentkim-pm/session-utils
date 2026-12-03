<!-- PROJECT BADGES -->
<div align="center">

[![Packagist][packagist-badge]][packagist-url]
[![CI][ci-badge]][ci-url]
[![Stars][stars-badge]][stars-url]
[![License][license-badge]][license-url]

</div>


<!-- PROJECT LOGO -->
<br />
<div align="center">
  <img src="https://raw.githubusercontent.com/presentkim-pm/session-utils/main/assets/icon.png" alt="Logo" width="80" height="80"/>
  <h3>session-utils</h3>
  <p align="center">
    PocketMine-MP 플레이어별 세션을 자동으로 생성하고, 이벤트를 연결하고, 정리해 줍니다.

[Packagist][packagist-url] · [변경 내역](CHANGELOG.md) · [버그 제보][issues-url] · [기능 요청][issues-url]

[English README](README.md)

  </p>
</div>

```php
final class CombatSession extends Session implements LifecycleSession{
    protected function onStart() : void{ /* 플레이어 접속 */ }
    protected function onTerminate(string $reason) : void{ /* 플레이어 퇴장, 플러그인 비활성화 등 */ }

    #[SessionEventHandler(EntityDamageByEntityEvent::class)]
    public function onHit(EntityDamageByEntityEvent $event) : void{ /* 이 플레이어의 세션에서만 실행 */ }
}

new SessionManager($this, CombatSession::class); // 연결 작업은 이게 전부
```

-----

## 🌟 왜 session-utils인가요?

거의 모든 플러그인은 플레이어마다 상태를 가집니다. 영역 선택, 미니게임 상태, 튜토리얼 단계, 쿨다운 같은 것들입니다.
그래서 `PlayerJoinEvent` / `PlayerQuitEvent` 리스너, 플레이어로 키를 잡은 배열, 플레이어를 찾아서 나머지는 무시하는 이벤트 리스너,
플러그인 비활성화 시의 정리 코드를 매번 작성하게 됩니다. 이 라이브러리가 이를 한 번에 올바르게 처리합니다.

- **리스너 클래스 불필요** : 메서드에 `#[SessionEventHandler]`를 붙이면 해당 세션을 가진 플레이어에게만 실행됩니다
- **자동 라이프사이클** : 라이프사이클 세션은 접속 시(그리고 이미 접속해 있던 플레이어에게도) 생성되고 퇴장 시 종료됩니다
- **안전한 종료** : 소유 플러그인이 비활성화되면 매니저가 스스로 닫히므로 `onDisable()` 코드가 필요 없습니다
- **다단계 흐름** : `SessionSequence`로 튜토리얼, 퀘스트, 마법사형 흐름을 이어 붙일 수 있습니다
- **이벤트당 PMMP 리스너 하나** : 같은 이벤트를 듣는 여러 세션 타입이 하나의 등록된 리스너를 공유합니다
- **예측 가능한 종료 순서** : `onTerminate()`가 먼저, 그다음 `onSessionTerminated` 콜백이 실행되며 두 단계 모두 정확히 한 번만 실행됩니다
- **실패는 격리** : `onStart()`, `onTerminate()`, 콜백에서 발생한 예외는 서버로 던져지지 않고 로그로 남습니다
- **가벼운 상태도** : 플레이어별 값 하나나 쿨다운은 `PlayerMap`, `Cooldown`으로, 정리는 알아서
- **테스트됨** : 실제 서버 코드를 대상으로 PHP 8.4 / 8.5에서 실행합니다

## 🎯 사용 사례

| 만들려는 것                          | 사용할 것                                                 |
|--------------------------------------|-----------------------------------------------------------|
| 플레이어별 통계, 전투 태그, 스코어보드 | 라이프사이클 세션 (`LifecycleSession`)                    |
| 영역 선택, 건축 도구, 편집 모드      | `createSession()` / `removeSession()`을 쓰는 태스크 세션  |
| 튜토리얼, 퀘스트, 온보딩             | `SessionSequence`                                         |
| 확인 프롬프트, 채팅 입력 흐름        | 끝나면 스스로 종료하는 태스크 세션                        |
| 플레이어별 값 하나, 사용 쿨다운      | `PlayerMap`, `Cooldown`                                   |

-----

## 📦 설치

```sh
composer require presentkim/session-utils
```

| 요구사항 | 버전                                                              |
|----------|-------------------------------------------------------------------|
| 서버     | [axolotl-pm/PocketMine-MP][axolotl-url] (PocketMine-MP 5 포크)    |
| PHP      | **8.4** 이상                                                      |

session-utils는 플러그인이 아니라 Composer 라이브러리입니다. 플러그인을 배포용으로 빌드할 때는 라이브러리를 셰이딩(네임스페이스에
고유한 접두사를 붙이는 것)해서 `vendor/`와 함께 플러그인 `.phar`에 넣으세요. 그러면 플러그인마다 자기만의 사본을 갖게 되므로,
서로 다른 버전을 쓰는 플러그인끼리 충돌하지 않습니다.

`composer.json`의 `require`가 `pocketmine/pocketmine-mp`인 것은 플러그인 프로젝트가 PocketMine-MP API를 그 패키지 이름으로
의존하기 때문입니다. [axolotl-pm][axolotl-url] 포크는 이 저장소의 테스트와 정적 분석에만 쓰는 개발용 의존성입니다.

> 원본 PocketMine-MP 5.44 이하용 Poggit virion은 [`legacy/pmmp-5.44`][legacy-url] 브랜치에 보관되어 있습니다
> (더 이상 유지보수되지 않습니다).

-----

## 🧠 개념

|        | 라이프사이클 세션                  | 태스크 세션                   |
|--------|------------------------------------|-------------------------------|
| 인터페이스 | `LifecycleSession`             | (없음)                        |
| 생성   | `PlayerJoinEvent`에서 자동, 그리고 매니저 생성 시 이미 접속 중인 플레이어에게도 자동 | `createSession()`으로 수동 |
| 종료   | `PlayerQuitEvent`에서 자동         | `removeSession()` 또는 `terminate()`로 수동 |
| 용도   | 플레이어별 지속 상태               | 필요할 때 쓰는 기능 세션      |

- `SessionManager` 하나는 정확히 한 세션 클래스만 다룹니다. 세션 타입마다 매니저를 하나씩 만드세요.
- 세션은 한 플레이어에 속하며 시작부터 `terminate()`까지 **활성** 상태입니다. 세션은 매니저가 시작하므로
  플러그인 코드에서 `Session::start()`를 호출하지 않습니다.
  세션 안에서 `terminate()`를 호출하면 매니저에서 스스로 제거됩니다. 종료된 세션은 다시 시작할 수 없습니다.
- 라이프사이클 세션은 매니저가 매니저와 플레이어만 넘겨 생성하므로, 생성자에 추가 인자를 요구하면 안 됩니다.
  태스크 세션은 `createSession()`으로 추가 인자를 받을 수 있습니다.
- 이미 접속이 끊긴 플레이어에게는 세션이 만들어지지 않으며, `PlayerMap`도 그런 플레이어는 무시합니다.
- `SessionSequence`의 세션은 `SequenceSession`을 상속하며 라이프사이클 세션이 **아닙니다**.
- 소유 플러그인이 비활성화되면 매니저는 **스스로 닫힙니다** (모든 세션이 `PLUGIN_DISABLE`로 종료되고 모든 리스너가 분리됩니다).
  닫힌 매니저의 `createSession()`과 `getOrCreateSession()`은 `LogicException`을 던집니다.

-----

## 🚀 빠른 시작

### 1. 라이프사이클 세션 정의

`Session`을 상속하고 `LifecycleSession`을 구현하면 접속/퇴장 관리가 자동으로 됩니다.
이벤트 핸들러는 `#[SessionEventHandler]`로 선언하며 별도의 리스너 클래스는 필요 없습니다.

```php
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\player\PlayerInteractEvent;
use kim\present\utils\session\Session;
use kim\present\utils\session\LifecycleSession;
use kim\present\utils\session\listener\attribute\SessionEventHandler;

final class WorldEditSession extends Session implements LifecycleSession{

    /** @var array{float, float, float}|null */
    private ?array $pos1 = null;
    /** @var array{float, float, float}|null */
    private ?array $pos2 = null;

    protected function onStart() : void{
        $this->getPlayer()->sendMessage("WorldEdit 세션을 시작합니다.");
    }

    protected function onTerminate(string $reason) : void{
        // 상태 저장, 정리 작업 등
    }

    // 블록을 부수면(좌클릭) 첫 번째 위치로 선택
    #[SessionEventHandler(BlockBreakEvent::class)]
    public function onBlockBreak(BlockBreakEvent $event) : void{
        $pos = $event->getBlock()->getPosition();
        $this->pos1 = [$pos->x, $pos->y, $pos->z];
        $event->cancel();
    }

    // 블록을 우클릭하면 두 번째 위치로 선택
    #[SessionEventHandler(PlayerInteractEvent::class)]
    public function onInteract(PlayerInteractEvent $event) : void{
        if($event->getAction() !== PlayerInteractEvent::RIGHT_CLICK_BLOCK){
            return;
        }
        $pos = $event->getBlock()->getPosition();
        $this->pos2 = [$pos->x, $pos->y, $pos->z];

        if($this->pos1 !== null){
            $this->getPlayer()->sendMessage("영역을 선택했습니다.");
            // 다음 선택을 위해 상태를 초기화합니다. 라이프사이클 세션은 스스로 종료하면 안 됩니다.
            // 종료하면 플레이어가 다시 접속할 때까지 세션이 사라집니다.
            $this->pos1 = null;
            $this->pos2 = null;
        }
    }
}
```

#### 이벤트를 받는 세션

핸들러는 이벤트의 **주인**인 플레이어의 세션에서만 실행됩니다. 주인은 이벤트의 `getPlayer()`가 돌려주는 플레이어이고,
그 메서드가 없으면 `getEntity()`가 돌려주는 엔티티가 `Player`일 때 그 플레이어입니다. 그래서 `EntityDamageByEntityEvent`는
공격자가 아니라 피해자(맞은 엔티티)의 세션으로 갑니다. 공격자 쪽에서 반응하려면 피해자의 핸들러에서 공격자의 세션을 찾으면 됩니다.

```php
#[SessionEventHandler(EntityDamageByEntityEvent::class)]
public function onDamaged(EntityDamageByEntityEvent $event) : void{
    $attacker = $event->getDamager();
    if($attacker instanceof Player){
        $attackerSession = $this->sessionManager->getSession($attacker); // ?CombatSession
    }
}
```

두 메서드가 모두 없는 이벤트(예: `WorldLoadEvent`)는 세션으로 보낼 수 없습니다. 이런 이벤트의 핸들러는 매니저를 만들 때
플러그인 로그에 경고를 남기고 건너뜁니다.

PocketMine-MP의 `handleCancelled`와 마찬가지로 **취소된 이벤트는 기본적으로 건너뜁니다**(`handleCancelled: false`).
취소된 이벤트도 받으려면 `handleCancelled: true`를 지정하세요.

### 2. 플러그인에서 부트스트랩

```php
use pocketmine\plugin\PluginBase;
use kim\present\utils\session\SessionManager;

final class MyPlugin extends PluginBase{
    /** @var SessionManager<MyPlugin, WorldEditSession> */
    private SessionManager $sessionManager;

    protected function onEnable() : void{
        $this->sessionManager = new SessionManager($this, WorldEditSession::class);

        $this->sessionManager
            ->onSessionCreated(function(WorldEditSession $session) : void{
                // 예: 세션 시작 로그 남기기
            })
            ->onSessionTerminated(function(WorldEditSession $session, string $reason) : void{
                // 예: 상태를 DB에 저장
            });
    }

    // onDisable()은 필요 없습니다. MyPlugin이 비활성화되면 매니저가 스스로 닫히면서
    // 모든 세션을 SessionTerminateReasons::PLUGIN_DISABLE로 종료합니다.
}
```

설정은 이게 전부입니다. 접속하는 모든 플레이어가 `WorldEditSession`을 받고, `new SessionManager(...)`가 실행될 때
이미 접속해 있던 플레이어(예: 늦게 활성화된 경우)도 받습니다.

`onSessionCreated()`와 `onSessionTerminated()`는 각각 **콜백을 하나만** 보관하므로, 다시 등록하면 이전 콜백이 교체됩니다.
`onSessionCreated()`는 등록하는 즉시 이미 존재하는 모든 세션에 대해서도 실행됩니다. 그래서 위 콜백은 등록 전에
접속해 있던 플레이어의 세션도 받습니다.

### 3. 수동 세션 관리

```php
use kim\present\utils\session\SessionTerminateReasons;

// 필요할 때 세션 생성 (라이프사이클이 아닌 세션용). 추가 인자는 세션 생성자로 전달됩니다
$session = $this->sessionManager->createSession($player);

// 세션 조회 (없으면 null)
$session = $this->sessionManager->getSession($player);

// 세션 조회, 없으면 RuntimeException
$session = $this->sessionManager->getSessionOrThrow($player);

// 세션 조회, 없으면 새로 생성
$session = $this->sessionManager->getOrCreateSession($player);

// 모든 활성 세션
$sessions = $this->sessionManager->getAllSessions(); // list<WorldEditSession>

// 매니저를 소유한 플러그인
$plugin = $this->sessionManager->getPlugin(); // MyPlugin

// 세션, 플레이어, 런타임 ID 중 무엇으로든 세션 제거 (세션이 없는 플레이어는 무시)
$this->sessionManager->removeSession($player, SessionTerminateReasons::MANUAL);
$this->sessionManager->removeSession($session);
$this->sessionManager->removeSession($player->getId());

// 모든 세션을 종료하고 매니저는 계속 사용
$count = $this->sessionManager->terminateAll(SessionTerminateReasons::MAINTENANCE);

// 매니저를 일찍 닫기 (플러그인이 비활성화될 때도 자동으로 닫힙니다)
$this->sessionManager->close();
$this->sessionManager->isClosed(); // true. 이제 createSession()은 LogicException을 던집니다
```

`createSession()`은 플레이어에게 이미 세션이 있으면 기존 세션을 반환합니다. 플레이어가 이미 접속을 끊었거나, 세션을 만들거나
시작하는 중에 예외가 발생했거나(오류를 로그에 남기고 세션을 `START_FAILED`로 종료합니다), 세션이 `onStart()`에서
스스로 종료했다면 `onSessionCreated`를 호출하지 않고 `null`을 반환합니다.

### 4. 시퀀스 세션 정의

튜토리얼 같은 다단계 흐름은 `SequenceSession`을 상속하고 `next()`를 호출해 다음 단계로 넘어갑니다.
`next()`를 부른 이벤트를 다음 단계가 이어서 받는 일은 없습니다.

```php
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use kim\present\utils\session\sequence\SequenceSession;
use kim\present\utils\session\listener\attribute\SessionEventHandler;

final class TutorialStep1Session extends SequenceSession{

    protected function onStart() : void{
        $this->getPlayer()->sendMessage("1단계: 블록을 부수세요.");
    }

    protected function onTerminate(string $reason) : void{}

    #[SessionEventHandler(BlockBreakEvent::class)]
    public function onBlockBreak(BlockBreakEvent $event) : void{
        $this->getPlayer()->sendMessage("1단계 완료!");
        $this->next(); // TutorialStep2Session으로 넘어갑니다
    }
}

final class TutorialStep2Session extends SequenceSession{

    protected function onStart() : void{
        $this->getPlayer()->sendMessage("2단계: 블록을 설치하세요.");
    }

    protected function onTerminate(string $reason) : void{}

    #[SessionEventHandler(BlockPlaceEvent::class)]
    public function onBlockPlace(BlockPlaceEvent $event) : void{
        $this->getPlayer()->sendMessage("2단계 완료!");
        $this->next(); // 다음 단계가 없으면 onComplete 콜백이 실행됩니다
    }
}
```

### 5. 시퀀스 부트스트랩

```php
use pocketmine\plugin\PluginBase;
use pocketmine\player\Player;
use kim\present\utils\session\sequence\SessionSequence;

final class MyPlugin extends PluginBase{
    private SessionSequence $tutorialSequence;

    protected function onEnable() : void{
        $this->tutorialSequence = new SessionSequence($this,
            TutorialStep1Session::class,
            TutorialStep2Session::class,
        );

        $this->tutorialSequence->onComplete(function(Player $player) : void{
            $player->sendMessage("튜토리얼을 완료했습니다!");
            $this->saveProgress($player, completed: true);
        });
    }

    public function startTutorial(Player $player) : void{
        $progress = $this->loadProgress($player); // 예: 0, 1

        if($progress === 0){
            $session = $this->tutorialSequence->start($player);
        }else{
            // 플레이어가 그만둔 단계부터 이어서 시작 (인덱스 또는 클래스 이름)
            $session = $this->tutorialSequence->startFrom($player, $progress);
        }

        if($session === null){
            // 단계를 시작하지 못함 (플레이어가 접속을 끊었거나 오류가 로그에 남음)
        }
    }

    public function whereIsPlayer(Player $player) : ?int{
        return $this->tutorialSequence->getCurrentStep($player); // 0부터 시작하는 단계 인덱스, 없으면 null
    }
}
```

`start()`와 `startFrom()`은 먼저 플레이어가 다른 단계에 가지고 있던 세션을 `RESTART`로 종료하므로, 플레이어가 동시에 두 단계에
있는 일은 없습니다. 시작한 단계의 세션을 반환하며, 시작하지 못했다면 `null`입니다.
매니저와 마찬가지로 시퀀스도 플러그인이 비활성화되면 스스로 닫힙니다.

### 작은 플레이어별 상태: `PlayerMap`과 `Cooldown`

플레이어 상태마다 세션 클래스가 필요하지는 않습니다. 값 하나나 쿨다운이라면 가벼운 진입점을 쓰세요.

```php
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use kim\present\utils\session\Cooldown;
use kim\present\utils\session\PlayerMap;

final class MyPlugin extends PluginBase{
    /** @var PlayerMap<Vector3> 플레이어 => 마지막으로 클릭한 블록 */
    private PlayerMap $lastClicks;
    private Cooldown $useCooldown;

    protected function onEnable() : void{
        $this->lastClicks = new PlayerMap($this);   // 퇴장 때 비우고, 플러그인 비활성화 때 닫힘
        $this->useCooldown = Cooldown::seconds(1.5); // 또는 Cooldown::ticks(30)
    }

    public function onUse(Player $player, Vector3 $pos) : void{
        if(!$this->useCooldown->try($player)){
            $seconds = round($this->useCooldown->getRemainingSeconds($player), 1);
            $player->sendMessage("{$seconds}초 뒤에 다시 시도하세요");
            return;
        }
        $this->lastClicks->set($player, $pos);
    }
}
```

- `PlayerMap`은 플레이어가 나가면 그 항목을 지우고(`MONITOR` 우선순위라 다른 퇴장 핸들러는 값을 그대로 읽을 수 있음),
  플러그인이 비활성화되면 스스로 닫힙니다. `onRemove(fn(Player $player, $value) => ...)`는 맵에서 빠지는 모든 항목에 대해
  실행되므로 메뉴 닫기 같은 정리에 씁니다. 이 콜백에서 예외가 나도 로그만 남기고 `clear()`나 `close()`는 계속 진행됩니다.
  맵을 순회하는 도중에 항목을 지워도 안전합니다.
- `Cooldown`은 리스너가 필요 없습니다. 플레이어의 **UUID**로 구분하므로 다시 접속해도 진행 중인 쿨다운이 초기화되지 않고,
  끝난 항목은 스스로 정리합니다.
- 쿨다운은 **서버 틱** 기준입니다. 서버가 랙에 걸리면 같은 시간이라도 실제 시계보다 더 오래 걸립니다.
- `PlayerMap`은 다시 쓰이지 않는 플레이어 런타임 ID로 구분하므로, 다시 접속한 플레이어에게 값이 넘어가지 않습니다.
  항목은 퇴장할 때 지워집니다.

-----

## 📚 예제

<details>
<summary><b>타임아웃이 있는 태스크 세션</b></summary>

```php
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskHandler;
use kim\present\utils\session\Session;
use kim\present\utils\session\SessionManager;
use kim\present\utils\session\SessionTerminateReasons;
use kim\present\utils\session\listener\attribute\SessionEventHandler;

/**
 * @extends Session<SessionManager<MyPlugin, ConfirmSession>>
 */
final class ConfirmSession extends Session{
    private ?TaskHandler $timeout = null;

    /**
     * @param SessionManager<MyPlugin, ConfirmSession> $sessionManager
     */
    public function __construct(SessionManager $sessionManager, Player $player, private readonly string $question){
        parent::__construct($sessionManager, $player);
    }

    protected function onStart() : void{
        $this->getPlayer()->sendMessage("$this->question 10초 안에 'yes'를 입력하세요.");
        $this->timeout = $this->sessionManager->getPlugin()->getScheduler()->scheduleDelayedTask(
            new ClosureTask(fn() => $this->terminate(SessionTerminateReasons::TIMEOUT)),
            20 * 10
        );
    }

    protected function onTerminate(string $reason) : void{
        $this->timeout?->cancel();
    }

    #[SessionEventHandler(PlayerChatEvent::class)]
    public function onChat(PlayerChatEvent $event) : void{
        if(strtolower($event->getMessage()) === "yes"){
            $event->cancel();
            $this->terminate(SessionTerminateReasons::COMPLETED);
        }
    }
}

// $this->confirms = new SessionManager($this, ConfirmSession::class);
// $this->confirms->createSession($player, "섬을 삭제할까요?"); // 추가 인자는 생성자로 전달됩니다
```

`createSession($player, ...$args)`의 추가 인자는 매니저와 플레이어 다음 순서로 세션 생성자에 전달되므로,
태스크 세션이 필요한 데이터를 받을 수 있습니다. 라이프사이클 세션은 매니저가 자동으로 만들기 때문에 이 방법을 쓸 수 없습니다.

</details>

<details>
<summary><b>종료에 반응하기</b></summary>

```php
$this->sessionManager->onSessionTerminated(function(WorldEditSession $session, string $reason) : void{
    if($reason === SessionTerminateReasons::PLAYER_QUIT){
        $this->database->save($session->getPlayer()->getName(), $session->exportState());
    }
});
```

콜백의 파라미터는 구체적인 세션 클래스로 타입을 지정할 수 있습니다. 순서는 항상
`Session::onTerminate()`가 먼저, 그다음 콜백이며 두 단계 모두 정확히 한 번만 실행됩니다.

</details>

-----

## 📖 API 레퍼런스

### `SessionManager`

네임스페이스 `kim\present\utils\session`. 세션 클래스당 매니저 하나. `SessionManager<TPlugin, TSession>` 제네릭입니다.

| 메서드                                              | 설명                                                                                              |
|-----------------------------------------------------|---------------------------------------------------------------------------------------------------|
| `__construct(PluginBase $plugin, string $sessionClass)` | 세션의 이벤트 핸들러와 플러그인 비활성화 훅을 등록합니다. 이미 접속 중인 플레이어에게도 라이프사이클 세션을 생성합니다. `Session`이 아닌 클래스이거나 `SequenceSession`이면(`SessionSequence`를 쓰세요) `InvalidArgumentException` |
| `getPlugin(): TPlugin`                              | 이 매니저를 소유한 플러그인                                                                       |
| `getSessionClass(): class-string<TSession>`         | 이 매니저가 다루는 세션 클래스                                                                    |
| `getSession(Player\|int $playerOrId): ?TSession`    | 활성 세션 또는 `null`. 플레이어 또는 런타임 ID를 받습니다                                         |
| `getSessionOrThrow(Player\|int $playerOrId): TSession` | 활성 세션. 없으면 `RuntimeException`                                                           |
| `createSession(Player $player, mixed ...$args): ?TSession` | 세션을 만들고 시작하거나 기존 세션을 반환합니다. 플레이어가 접속 중이 아니거나, 시작에 실패했거나(로그 기록), 세션이 `onStart()`에서 끝났다면 `null`. 닫혀 있으면 `LogicException` |
| `getOrCreateSession(Player $player): ?TSession`     | 기존 세션 또는 새로 만든 세션                                                                     |
| `getAllSessions(): list<TSession>`                  | 모든 활성 세션                                                                                    |
| `removeSession(Session\|Player\|int $session, string $reason = MANUAL): void` | 세션(또는 플레이어, 런타임 ID)을 종료하고 제거합니다. 세션이 없거나 넘겨진 `Session` 객체가 오래된 것이면 아무 일도 하지 않습니다 |
| `terminateAll(string $reason = MANUAL): int`        | 모든 세션을 종료하고 종료한 개수를 반환합니다                                                     |
| `onSessionCreated(Closure $callback): self`         | `fn(TSession): void`, 세션이 생성되고 시작된 뒤, 그리고 이미 있는 모든 세션에 대해 즉시 호출됩니다. 콜백은 하나만 보관하며 새로 등록하면 교체됩니다. 시작 실패 시에는 호출되지 않음 |
| `onSessionTerminated(Closure $callback): self`      | `fn(TSession, string $reason): void`, `onTerminate()` 이후 호출. 콜백은 하나만 보관                |
| `close(string $reason = PLUGIN_DISABLE): void`      | 모든 세션을 종료하고 모든 리스너를 분리합니다. 여러 번 호출해도 안전합니다                        |
| `isClosed(): bool`                                  | `close()`가 호출되었는지 여부                                                                     |

### `Session`

| 메서드                                  | 설명                                                                   |
|-----------------------------------------|------------------------------------------------------------------------|
| `getPlayer(): Player`                   | 소유 플레이어                                                          |
| `isActive(): bool`                      | 시작부터 `terminate()`까지 `true`                                      |
| `terminate(string $reason = MANUAL)`    | 이 세션을 매니저에서 제거합니다. 이미 종료되었다면 아무 일도 하지 않습니다 |
| `start(): void`                         | **내부용**, 매니저가 호출합니다. 세션이 종료된 뒤에 호출하면 `LogicException` |
| `protected onStart(): void`             | 훅. 세션이 시작될 때 한 번 호출                                        |
| `protected onTerminate(string $reason)` | 훅. 세션이 끝날 때 한 번 호출                                          |

### `PlayerMap<T>`

| 메서드                                          | 설명                                                                  |
|-------------------------------------------------|-----------------------------------------------------------------------|
| `__construct(PluginBase $plugin)`               | 퇴장 때 항목을 지우고 플러그인 비활성화 때 맵을 닫음                  |
| `get(Player $player): ?T`                       | 값, 없으면 `null`                                                     |
| `getOrCreate(Player $player, Closure $factory): T` | 값. 없으면 `fn(Player): T`로 만들어 저장한 뒤 반환                 |
| `set(Player $player, T $value): void`           | 값 저장. 접속이 끊긴 플레이어면 무시, 닫힌 맵이면 `LogicException`    |
| `has(Player $player): bool`                     | 값이 있는지(`null` 포함)                                              |
| `remove(Player $player): ?T`                    | 값을 지우고 반환                                                      |
| `onRemove(Closure $callback): self`             | `fn(Player, T): void`, 맵에서 빠지는 모든 항목마다 호출(`set()` 제외). 예외는 로그로 남김 |
| `clear(): void` / `close(): void` / `isClosed(): bool` | 모든 항목 삭제 / 리스너까지 해제                               |
| `getPlayers(): list<Player>`, `count()`, `foreach` | 값이 있는 플레이어, 개수, `Player => T` 순회(순회 중 항목 삭제 가능) |

### `Cooldown`

| 메서드                                           | 설명                                                 |
|--------------------------------------------------|------------------------------------------------------|
| `static ticks(int $ticks, ?Closure $clock = null): Cooldown` | `$ticks` 서버 틱짜리 쿨다운. `$clock`은 현재 틱을 돌려주는 `fn(): int`이며 기본값은 서버 틱입니다(테스트에 유용) |
| `static seconds(float $seconds, ?Closure $clock = null): Cooldown` | 초 단위, 틱으로 올림               |
| `getDuration(): int`                             | 쿨다운 길이(틱)                                      |
| `try(Player $player): bool`                      | 준비됐으면 쿨다운을 시작하고 `true`, 아니면 `false`  |
| `isReady(Player $player): bool`                  | 쿨다운이 끝났는지                                    |
| `getRemainingTicks(Player $player): int`         | 남은 틱, 준비됐으면 `0`                              |
| `getRemainingSeconds(Player $player): float`     | 기준 틱 속도로 환산한 남은 초, 준비됐으면 `0.0`      |
| `start(Player $player): void`                    | 쿨다운 시작 또는 재시작                              |
| `remove(Player $player): void`                   | 한 명의 쿨다운 종료. `reset()`도 같은 일을 하지만 **deprecated**입니다 |
| `clear(): void`                                  | 전체 쿨다운 종료                                     |

두 팩토리 메서드 모두 음수를 넘기면 `InvalidArgumentException`을 던집니다.

### `SequenceSession`과 `SessionSequence`

네임스페이스 `kim\present\utils\session\sequence`.

| 메서드                                             | 설명                                                                                     |
|----------------------------------------------------|------------------------------------------------------------------------------------------|
| `SequenceSession::next(string $reason = COMPLETED)` | 이 세션을 종료하고 다음 단계를 시작하며, 마지막 단계라면 `onComplete`를 호출합니다. 세션이 더 이상 활성 상태가 아니면 아무 일도 하지 않습니다 |
| `new SessionSequence(PluginBase $plugin, string ...$sessionClasses)` | 순서대로의 단계. 클래스가 없거나, `SequenceSession`이 아니거나, `LifecycleSession`을 구현하면 `InvalidArgumentException` |
| `start(Player $player): ?SequenceSession`          | 첫 단계부터 시작. 그 단계의 세션을 반환하며, 시작하지 못하면 `null`                      |
| `startFrom(Player $player, int\|string $step): ?SequenceSession` | 0부터 시작하는 인덱스 또는 세션 클래스 이름으로 시작. 시작하지 못하면 `null`. 알 수 없는 단계면 `InvalidArgumentException` |
| `getCurrentStep(Player $player): ?int`             | 플레이어의 현재 단계 인덱스(0부터 시작) 또는 `null`                                      |
| `getSessionClassAt(int $index): ?string`           | 해당 단계의 세션 클래스. 범위를 벗어나면 `null`                                          |
| `onComplete(Closure $callback): self`              | `fn(Player): void`, 마지막 단계가 `next()`를 호출하면 실행                               |
| `terminateAll(string $reason = MANUAL): int`       | 모든 단계의 활성 세션을 종료하고 종료한 개수를 반환                                      |
| `close(string $reason = PLUGIN_DISABLE): void`     | 모든 단계의 매니저를 닫습니다. 플러그인이 비활성화될 때도 자동으로 실행됩니다            |

`SequenceSessionManager`는 `final`인 내부 클래스이며 `SessionSequence`만 생성합니다.

### `#[SessionEventHandler]`

```php
#[SessionEventHandler(string $eventClass, int $priority = EventPriority::NORMAL, bool $handleCancelled = false)]
```

한 메서드에 여러 번 붙여 서로 다른 이벤트를 처리할 수 있습니다. `handleCancelled`의 기본값은 PocketMine-MP와 같은 `false`입니다.
메서드는 `public`이어야 하고 `$eventClass`를 받을 수 있는, null을 허용하지 않는 `Event` 파라미터를 정확히 하나만 받아야 하며,
이벤트에는 플레이어(`getPlayer()` 또는 `getEntity()`, [이벤트를 받는 세션](#이벤트를-받는-세션) 참고)가 있어야 합니다.
그렇지 않으면 플러그인 로그에 경고가 남고 핸들러를 건너뜁니다.

### 종료 사유

`terminate(string $reason)`은 아무 문자열이나 받습니다. 내장 상수는 `final` 클래스인 `SessionTerminateReasons`가 제공합니다.
상수를 가져다 쓰는 용도이며 구현할 수는 없습니다.

| 상수             | 값                 | 설명                                              |
|------------------|--------------------|---------------------------------------------------|
| `MANUAL`         | `"manual"`         | 플러그인 코드가 명시적으로 종료                   |
| `PLAYER_QUIT`    | `"player_quit"`    | 플레이어 퇴장                                     |
| `PLUGIN_DISABLE` | `"plugin_disable"` | 소유 플러그인이 비활성화됨                        |
| `START_FAILED`   | `"start_failed"`   | `onStart()`에서 예외 발생. 시작 실패 뒤 이 사유로 `onTerminate()`가 실행됩니다 |
| `COMPLETED`      | `"completed"`      | 세션이 종료 상태에 도달                           |
| `CANCELLED`      | `"cancelled"`      | 완료 전에 세션 포기                               |
| `TIMEOUT`        | `"timeout"`        | 세션이 허용 시간 초과                             |
| `RESTART`        | `"restart"`        | 새로 시작하기 위해 세션 종료                      |
| `MAINTENANCE`    | `"maintenance"`    | 서버 점검                                         |

-----

## 🩺 작동하지 않을 때

**핸들러가 호출되지 않아요**

- 메서드가 `public`이어야 하고, null을 허용하지 않는 `Event` 파라미터를 정확히 하나만 받아야 하며, 그 타입이 어트리뷰트의
  이벤트 클래스를 받을 수 있어야 합니다. 그렇지 않으면 매니저를 만들 때 플러그인 로그에 경고가 남습니다.
- 이벤트에 플레이어가 있어야 합니다. `getPlayer()`가 있거나, `getEntity()`가 `Player`를 돌려줘야 합니다.
  피해 이벤트는 공격자가 아니라 피해자의 세션이 받습니다.
- 다른 플러그인이 이벤트를 취소했을 수 있습니다. `handleCancelled: true`가 아니면 취소된 이벤트는 건너뜁니다.
- 플레이어가 **이 매니저**의 세션을 가지고 있어야 합니다. 라이프사이클 세션이거나 `createSession()`으로 만든 세션이어야 합니다.

**`getSession()`이나 `createSession()`이 `null`을 돌려줘요**

- 플레이어가 접속을 끊었습니다. 킥당한 플레이어에게는 세션이 만들어지지 않습니다.
- 매니저가 닫혔습니다(플러그인이 비활성화됨). 이 경우 `createSession()`은 `null` 대신 `LogicException`을 던집니다.
- 세션 시작에 실패했습니다. 플러그인 로그에서 `Failed to start session`을 찾아보세요. `onStart()`에서 스스로 종료한
  세션도 `null`이 됩니다.
- 세션이 이미 끝났습니다. 플레이어가 나갔거나, 시간이 초과됐거나, `removeSession()`으로 제거된 경우입니다.

-----

## 🏗️ 아키텍처

<details>
<summary><b>클래스 다이어그램, 이벤트 흐름, 구성 요소</b></summary>

```mermaid
classDiagram
direction LR

class Session {
    <<abstract>>
    -Player player
    -SessionManager sessionManager
    -bool active
    +getPlayer() Player
    +isActive() bool
    +start() void
    +terminate(reason) void
    +finalizeTermination(reason) void
    #onStart() void
    #onTerminate(reason) void
}

class SequenceSession {
    <<abstract>>
    #next(reason) void
}

class LifecycleSession {
    <<interface>>
}

class SessionManager~TPlugin, TSession~ {
    -array sessions
    -list eventBindingList
    +getPlugin() TPlugin
    +getSession(playerOrId) TSession?
    +getSessionOrThrow(playerOrId) TSession
    +getOrCreateSession(player) TSession?
    +createSession(player, ...args) TSession?
    +getAllSessions() list~TSession~
    +removeSession(session, reason) void
    +terminateAll(reason) int
    +close(reason) void
    +isClosed() bool
    +getSessionClass() class-string
    +onSessionCreated(callback) self
    +onSessionTerminated(callback) self
}

class SequenceSessionManager {
    <<final>>
    +setNext(manager) void
    +setOnExhausted(callback) void
    +progressNext(player, reason) void
}

class SessionSequence {
    +start(player) SequenceSession?
    +startFrom(player, step) SequenceSession?
    +getCurrentStep(player) int?
    +close(reason) void
    +onComplete(callback) self
    +terminateAll(reason) int
}

class SessionEventListenerRegistry {
    <<singleton>>
    -array listeners
    +attachBinding(binding, plugin) void
    +detachBinding(binding) void
}

class SessionEventListener {
    -array eventDispatchers
    -RegisteredListener registeredListener
    +onEvent(event) void
    +attachBinding(dispatcher) void
    +detachBinding(dispatcher) void
    +hasDispatchers() bool
}

class BaseSessionEventDispatcher {
    <<abstract>>
    +string eventKey
    +string eventClass
    +int priority
    +bool handleCancelled
    +string methodName
    +resolveTarget(player) object?
    +dispatch(event, target) void
}

class SessionMethodDispatcher {
    +dispatch(event, target) void
}

class ManagerMethodDispatcher {
    +dispatch(event, target) void
}

class SessionEventHandler {
    <<attribute>>
    +string eventClass
    +int priority
    +bool handleCancelled
}

Session <|-- SequenceSession
Session <|-- LifecycleSession
SessionManager <|-- SequenceSessionManager
SessionSequence --> SequenceSessionManager : creates and chains
SequenceSessionManager --> SequenceSession : manages
SessionManager --> Session : manages
SessionManager --> SessionEventListenerRegistry : registers via
SessionEventListenerRegistry --> SessionEventListener : owns one per plugin and eventKey
SessionEventListener --> BaseSessionEventDispatcher : dispatches to
BaseSessionEventDispatcher <|-- SessionMethodDispatcher
BaseSessionEventDispatcher <|-- ManagerMethodDispatcher
SessionMethodDispatcher ..> SessionEventHandler : created from
```

### 이벤트 흐름

```
PMMP가 이벤트 발생
  → SessionEventListener::onEvent()
    → 이벤트의 플레이어 확인 (getPlayer(), 없으면 getEntity()). 없으면 건너뜀
    → 모든 디스패처의 대상을 먼저 확정 (그 사이 새로 만들어진 세션은 이 이벤트를 받지 않음)
    → [디스패치 도중 취소됨? handleCancelled=false면 중단]
    → BaseSessionEventDispatcher::dispatch()
      ├─ SessionMethodDispatcher → 플레이어의 세션 → Session::{methodName}(event)
      └─ ManagerMethodDispatcher → SessionManager::{methodName}(event)
```

### 구성 요소

- **`SessionEventListenerRegistry`** (싱글톤)는 `(플러그인, eventClass, priority, handleCancelled)`마다 PMMP 리스너를 하나만 유지합니다.
  같은 플러그인의 여러 세션 타입이 같은 이벤트를 처리하면 이를 공유합니다. PocketMine-MP는 플러그인이 비활성화되면 그 플러그인의
  리스너를 해제하므로, 플러그인끼리 리스너를 공유하지 않습니다. 덕분에 하나의 Composer 사본을 여러 플러그인이 함께 써도 안전합니다.
- **`SessionEventListener`**는 그런 키 하나에 대해 등록된 리스너입니다. 이벤트의 플레이어를 찾고
  ([이벤트를 받는 세션](#이벤트를-받는-세션) 참고) 첫 핸들러가 실행되기 전에 모든 디스패처의 대상을 확정한 뒤,
  등록 순서대로 디스패처에 전달하며 디스패치 도중의 취소 상태를 존중합니다.
  플레이어를 얻는 방식은 이벤트마다가 아니라 이벤트 클래스마다 한 번(`PlayerSource`) 정해집니다.
- **`BaseSessionEventDispatcher`**는 리스너 설정을 가지고 `dispatch()`를 정의합니다.
  `SessionMethodDispatcher`는 플레이어의 활성 세션에 바인딩된 메서드를 호출하고,
  `ManagerMethodDispatcher`는 매니저의 메서드를 호출합니다 (접속/퇴장에 사용).
- **`SequenceSessionManager`**는 `SessionSequence`가 단계마다 만드는 `final` 내부 매니저입니다. 직접 사용하지 마세요.
- **종료**는 `terminate()`, `removeSession()`, 퇴장, 재시작, `close()` 중 무엇이 계기이든 항상 `onTerminate()`가 먼저,
  그다음 `onSessionTerminated` 콜백이 각각 한 번씩 실행됩니다.

### 파일 구조

```
src/kim/present/utils/session/
├── Session.php
├── LifecycleSession.php
├── SessionManager.php
├── SessionTerminateReasons.php
├── PlayerMap.php
├── Cooldown.php
├── sequence/
│   ├── SequenceSession.php
│   ├── SequenceSessionManager.php
│   └── SessionSequence.php
└── listener/
    ├── PlayerSource.php
    ├── SessionEventListener.php
    ├── SessionEventListenerRegistry.php
    ├── attribute/
    │   └── SessionEventHandler.php
    └── dispatcher/
        ├── BaseSessionEventDispatcher.php
        ├── SessionMethodDispatcher.php
        └── ManagerMethodDispatcher.php
```

</details>

-----

## 🧪 개발

```sh
composer install --ignore-platform-req='ext-*'
composer analyse # PHPStan 레벨 9 + strict rules
composer test
```

테스트는 네이티브 확장 없이 실제 `axolotl-pm/pocketmine-mp` 코드를 사용합니다.

-----

## 📄 라이선스

**MIT** 라이선스로 배포됩니다. 자세한 내용은 [LICENSE][license-url]를 참고하세요.


[packagist-badge]: https://img.shields.io/packagist/v/presentkim/session-utils.svg?style=for-the-badge

[packagist-url]: https://packagist.org/packages/presentkim/session-utils

[ci-badge]: https://img.shields.io/github/actions/workflow/status/presentkim-pm/session-utils/ci.yml?branch=main&style=for-the-badge

[ci-url]: https://github.com/presentkim-pm/session-utils/actions/workflows/ci.yml

[stars-badge]: https://img.shields.io/github/stars/presentkim-pm/session-utils.svg?style=for-the-badge

[license-badge]: https://img.shields.io/github/license/presentkim-pm/session-utils.svg?style=for-the-badge

[stars-url]: https://github.com/presentkim-pm/session-utils/stargazers

[issues-url]: https://github.com/presentkim-pm/session-utils/issues

[license-url]: https://github.com/presentkim-pm/session-utils/blob/main/LICENSE

[legacy-url]: https://github.com/presentkim-pm/session-utils/tree/legacy/pmmp-5.44

[axolotl-url]: https://github.com/axolotl-pm/PocketMine-MP
