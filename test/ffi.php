<?php
$exports = [];
$avar = require dirname(__DIR__) . '/src/Effect/AVar.php';
$util = (object) [
    'left' => fn($v) => ['left', $v],
    'right' => fn($v) => ['right', $v],
    'nothing' => ['nothing'],
    'just' => fn($v) => ['just', $v],
    'killed' => fn($v) => ['killed', $v],
    'empty' => ['empty'],
    'filled' => fn($v) => ['filled', $v],
];
$checks = 0;
function same($expected, $actual)
{
    global $checks;
    if ($expected !== $actual) {
        throw new Exception('Unexpected AVar result: ' . var_export($actual, true));
    }
    $checks++;
}
$var = $avar['empty']();
same(['empty'], $avar['_status']($util, $var)());
same(['nothing'], $avar['_tryReadVar']($util, $var)());
same(true, $avar['_tryPutVar']($util, 42, $var)());
same(false, $avar['_tryPutVar']($util, 43, $var)());
same(['just', 42], $avar['_tryReadVar']($util, $var)());
same(['just', 42], $avar['_tryTakeVar']($util, $var)());
same(['empty'], $avar['_status']($util, $var)());
$events = [];
$callback = function ($label) use (&$events) {
    return function ($value) use (&$events, $label) {
        return function () use (&$events, $label, $value) {
            $events[] = [$label, $value];
        };
    };
};
$avar['_readVar']($util, $var, $callback('read'))();
$cancel = $avar['_takeVar']($util, $var, $callback('canceled'))();
$avar['_takeVar']($util, $var, $callback('take'))();
$cancel();
$avar['_putVar']($util, 44, $var, $callback('put'))();
same([['read', ['right', 44]], ['take', ['right', 44]], ['put', ['right', null]]], $events);
$events = [];
$avar['_putVar']($util, 1, $var, $callback('put1'))();
$avar['_putVar']($util, 2, $var, $callback('put2'))();
$cancel = $avar['_putVar']($util, 3, $var, $callback('put3'))();
$avar['_putVar']($util, 4, $var, $callback('put4'))();
$cancel();
same(['just', 1], $avar['_tryTakeVar']($util, $var)());
same(['just', 2], $avar['_tryTakeVar']($util, $var)());
same(['just', 4], $avar['_tryTakeVar']($util, $var)());
same([['put1', ['right', null]], ['put2', ['right', null]], ['put4', ['right', null]]], $events);
$events = [];
$avar['_readVar']($util, $var, $callback('read'))();
$avar['_takeVar']($util, $var, $callback('take'))();
$error = new Exception('dead');
$avar['_killVar']($util, $error, $var)();
same([['read', ['left', $error]], ['take', ['left', $error]]], $events);
same(['killed', $error], $avar['_status']($util, $var)());
echo "$checks AVar checks passed\n";
