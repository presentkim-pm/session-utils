<?php

declare(strict_types=1);

namespace kim\present\utils\session\tests\Fixture;

use kim\present\utils\session\Session;
use kim\present\utils\session\SessionManager;
use kim\present\utils\session\SessionTerminateReasons;
use pocketmine\plugin\PluginBase;

/** @extends Session<SessionManager<PluginBase, TerminateOnStartSession>> */
final class TerminateOnStartSession extends Session{

    /** @var list<string> */
    public static array $log = [];

    protected function onStart() : void{
        self::$log[] = "start";
        $this->terminate(SessionTerminateReasons::CANCELLED);
    }

    protected function onTerminate(string $reason) : void{
        self::$log[] = "onTerminate:$reason";
    }
}
