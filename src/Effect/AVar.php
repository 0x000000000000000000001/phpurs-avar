<?php
declare(strict_types=1);

namespace Effect\AVar;

// A single-cell queue uses head only; last is populated from two cells onward.
final class AVarMutableQueue
{
    public ?AVarMutableCell $head = null;
    public ?AVarMutableCell $last = null;
    public int $size = 0;
}

final class AVarMutableCell
{
    public ?AVarMutableQueue $queue;
    public mixed $value;
    public ?AVarMutableCell $next = null;
    public ?AVarMutableCell $prev = null;

    public function __construct(AVarMutableQueue $queue, mixed $value)
    {
        $this->queue = $queue;
        $this->value = $value;
    }
}

final class AVar
{
    public bool $draining = false;
    public mixed $error = null;
    public mixed $value;
    public AVarMutableQueue $takes;
    public AVarMutableQueue $reads;
    public AVarMutableQueue $puts;

    public function __construct(mixed $value)
    {
        $this->value = $value;
        $this->takes = new AVarMutableQueue();
        $this->reads = new AVarMutableQueue();
        $this->puts = new AVarMutableQueue();
    }
}

function avarEmptySentinel(): \stdClass
{
    static $sentinel = null;
    return $sentinel ??= new \stdClass();
}

function putLast(AVarMutableQueue $queue, mixed $value): AVarMutableCell
{
    $cell = new AVarMutableCell($queue, $value);
    switch ($queue->size) {
        case 0:
            $queue->head = $cell;
            break;
        case 1:
            $cell->prev = $queue->head;
            $queue->head->next = $cell;
            $queue->last = $cell;
            break;
        default:
            $cell->prev = $queue->last;
            $queue->last->next = $cell;
            $queue->last = $cell;
            break;
    }
    $queue->size++;
    return $cell;
}

function takeLast(AVarMutableQueue $queue): mixed
{
    switch ($queue->size) {
        case 0:
            return null;
        case 1:
            $cell = $queue->head;
            $queue->head = null;
            break;
        case 2:
            $cell = $queue->last;
            $queue->head->next = null;
            $queue->last = null;
            break;
        default:
            $cell = $queue->last;
            $queue->last = $cell->prev;
            $queue->last->next = null;
            break;
    }
    $cell->prev = null;
    $cell->queue = null;
    $queue->size--;
    return $cell->value;
}

function takeHead(AVarMutableQueue $queue): mixed
{
    switch ($queue->size) {
        case 0:
            return null;
        case 1:
            $cell = $queue->head;
            $queue->head = null;
            break;
        case 2:
            $cell = $queue->head;
            $queue->last->prev = null;
            $queue->head = $queue->last;
            $queue->last = null;
            break;
        default:
            $cell = $queue->head;
            $queue->head = $cell->next;
            $queue->head->prev = null;
            break;
    }
    $cell->next = null;
    $cell->queue = null;
    $queue->size--;
    return $cell->value;
}

function deleteCell(AVarMutableCell $cell): void
{
    if ($cell->queue === null) {
        return;
    }
    if ($cell->queue->last === $cell) {
        takeLast($cell->queue);
        return;
    }
    if ($cell->queue->head === $cell) {
        takeHead($cell->queue);
        return;
    }
    if ($cell->prev !== null) {
        $cell->prev->next = $cell->next;
    }
    if ($cell->next !== null) {
        $cell->next->prev = $cell->prev;
    }
    $cell->queue->size--;
    $cell->queue = null;
    $cell->value = null;
    $cell->next = null;
    $cell->prev = null;
}

function drainVar(object $util, AVar $avar): void
{
    if ($avar->draining) {
        return;
    }

    $empty = avarEmptySentinel();
    $puts = $avar->puts;
    $takes = $avar->takes;
    $reads = $avar->reads;

    $avar->draining = true;

    try {
        while (true) {
            $put = null;
            $read = null;
            $take = null;
            $value = $avar->value;
            // Readers queued by a callback wait for the next drain iteration.
            $readCount = $reads->size;

            if ($avar->error !== null) {
                $value = ($util->left)($avar->error);
                while (($put = takeHead($puts)) !== null) {
                    ($put->cb)($value);
                }
                while (($read = takeHead($reads)) !== null) {
                    $read($value);
                }
                while (($take = takeHead($takes)) !== null) {
                    $take($value);
                }
                break;
            }

            if ($value === $empty && ($put = takeHead($puts)) !== null) {
                $avar->value = $value = $put->value;
            }

            if ($value !== $empty) {
                $take = takeHead($takes);
                while ($readCount-- > 0 && ($read = takeHead($reads)) !== null) {
                    $read(($util->right)($value));
                }
                if ($take !== null) {
                    $avar->value = $empty;
                    $take(($util->right)($value));
                }
            }

            if ($put !== null) {
                ($put->cb)(($util->right)(null));
            }

            if (
                ($avar->value === $empty && $puts->size === 0) ||
                ($avar->value !== $empty && $takes->size === 0)
            ) {
                break;
            }
        }
    } finally {
        $avar->draining = false;
    }
}

#[\PhpursExport('empty')]
function emptyVar(): AVar
{
    return new AVar(avarEmptySentinel());
}

function _newVar(mixed $value): AVar
{
    return new AVar($value);
}

function _killVar(object $util, mixed $error, AVar $avar): \Closure
{
    return static function () use ($util, $error, $avar): void {
        if ($avar->error === null) {
            $avar->error = $error;
            $avar->value = avarEmptySentinel();
            drainVar($util, $avar);
        }
    };
}

function _putVar(object $util, mixed $value, AVar $avar, callable $cb): \Closure
{
    return static function () use ($util, $value, $avar, $cb): \Closure {
        $cell = putLast($avar->puts, (object) ['cb' => $cb, 'value' => $value]);
        drainVar($util, $avar);
        return static function () use ($cell): void {
            deleteCell($cell);
        };
    };
}

function _takeVar(object $util, AVar $avar, callable $cb): \Closure
{
    return static function () use ($util, $avar, $cb): \Closure {
        $cell = putLast($avar->takes, $cb);
        drainVar($util, $avar);
        return static function () use ($cell): void {
            deleteCell($cell);
        };
    };
}

function _readVar(object $util, AVar $avar, callable $cb): \Closure
{
    return static function () use ($util, $avar, $cb): \Closure {
        $cell = putLast($avar->reads, $cb);
        drainVar($util, $avar);
        return static function () use ($cell): void {
            deleteCell($cell);
        };
    };
}

function _tryPutVar(object $util, mixed $value, AVar $avar): \Closure
{
    return static function () use ($util, $value, $avar): bool {
        if ($avar->value === avarEmptySentinel() && $avar->error === null) {
            $avar->value = $value;
            drainVar($util, $avar);
            return true;
        }
        return false;
    };
}

function _tryTakeVar(object $util, AVar $avar): \Closure
{
    return static function () use ($util, $avar): mixed {
        $empty = avarEmptySentinel();
        $value = $avar->value;
        if ($value === $empty) {
            return $util->nothing;
        }
        $avar->value = $empty;
        drainVar($util, $avar);
        return ($util->just)($value);
    };
}

function _tryReadVar(object $util, AVar $avar): \Closure
{
    return static function () use ($util, $avar): mixed {
        if ($avar->value === avarEmptySentinel()) {
            return $util->nothing;
        }
        return ($util->just)($avar->value);
    };
}

function _status(object $util, AVar $avar): \Closure
{
    return static function () use ($util, $avar): mixed {
        if ($avar->error !== null) {
            return ($util->killed)($avar->error);
        }
        if ($avar->value === avarEmptySentinel()) {
            return $util->empty;
        }
        return ($util->filled)($avar->value);
    };
}
