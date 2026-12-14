<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Effect/AVar.php';

use function Effect\AVar\_killVar;
use function Effect\AVar\_newVar;
use function Effect\AVar\_putVar;
use function Effect\AVar\_readVar;
use function Effect\AVar\_status;
use function Effect\AVar\_takeVar;
use function Effect\AVar\_tryPutVar;
use function Effect\AVar\_tryReadVar;
use function Effect\AVar\_tryTakeVar;
use function Effect\AVar\emptyVar;

$util = (object) [
    'left' => static fn($v) => ['left', $v],
    'right' => static fn($v) => ['right', $v],
    'nothing' => ['nothing'],
    'just' => static fn($v) => ['just', $v],
    'killed' => static fn($v) => ['killed', $v],
    'empty' => ['empty'],
    'filled' => static fn($v) => ['filled', $v],
];
$checks = 0;

function same(mixed $expected, mixed $actual): void
{
    global $checks;
    if ($expected !== $actual) {
        throw new Exception('Unexpected AVar result: ' . var_export($actual, true));
    }
    $checks++;
}

$var = emptyVar();
same(['empty'], _status($util, $var)());
same(['nothing'], _tryReadVar($util, $var)());
same(true, _tryPutVar($util, 42, $var)());
same(false, _tryPutVar($util, 43, $var)());
same(['just', 42], _tryReadVar($util, $var)());
same(['just', 42], _tryTakeVar($util, $var)());
same(['empty'], _status($util, $var)());

$filled = _newVar(99);
same(['filled', 99], _status($util, $filled)());

$events = [];
$callback = static function (string $label) use (&$events): Closure {
    return static function (mixed $value) use (&$events, $label): void {
        $events[] = [$label, $value];
    };
};

_readVar($util, $var, $callback('read'))();
$cancel = _takeVar($util, $var, $callback('canceled'))();
_takeVar($util, $var, $callback('take'))();
$cancel();
_putVar($util, 44, $var, $callback('put'))();
same([['read', ['right', 44]], ['take', ['right', 44]], ['put', ['right', null]]], $events);

$events = [];
_putVar($util, 1, $var, $callback('put1'))();
_putVar($util, 2, $var, $callback('put2'))();
$cancel = _putVar($util, 3, $var, $callback('put3'))();
_putVar($util, 4, $var, $callback('put4'))();
$cancel();
same(['just', 1], _tryTakeVar($util, $var)());
same(['just', 2], _tryTakeVar($util, $var)());
same(['just', 4], _tryTakeVar($util, $var)());
same([['put1', ['right', null]], ['put2', ['right', null]], ['put4', ['right', null]]], $events);

$events = [];
_readVar($util, $var, $callback('read'))();
_takeVar($util, $var, $callback('take'))();
$error = new Exception('dead');
_killVar($util, $error, $var)();
same([['read', ['left', $error]], ['take', ['left', $error]]], $events);
same(['killed', $error], _status($util, $var)());

echo "$checks AVar checks passed\n";
