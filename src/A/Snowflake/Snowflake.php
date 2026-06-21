<?php

declare(strict_types=1);

namespace A\Snowflake;

use A\Time;
use A\Timer;

use function A\asleep;

/**
 * 64-bit unique identifier generator.
 *
 * @link https://blog.twitter.com/engineering/en_us/a/2010/announcing-snowflake.html
 * @link https://github.com/twitter-archive/snowflake/tree/snowflake-2010
 */
class Snowflake implements \Stringable
{
    public const SIGN_SIZE = 1;
    public const TIME_SIZE = 41;
    public const NODE_SIZE = 10;
    public const SEQN_SIZE = 12;

    public const SEQN_POS = 0;
    public const NODE_POS = self::SEQN_SIZE;
    public const TIME_POS = self::NODE_POS + self::NODE_SIZE;

    public const TIME_MAX = (1 << self::TIME_SIZE) - 1;
    public const NODE_MAX = (1 << self::NODE_SIZE) - 1;
    public const SEQN_MAX = (1 << self::SEQN_SIZE) - 1;

    protected static int $epoch = 0;

    protected static int $time = -1;

    protected static int $node = 0;

    protected static int $seqn = 0;

    protected static ?Timer $timer = null;

    public function __construct(protected(set) int $id)
    {
    }

    public function __get(string $name) : mixed
    {
        return match ($name)
        {
            'time' => ($this->id >> self::TIME_POS) & self::TIME_MAX,
            'node' => ($this->id >> self::NODE_POS) & self::NODE_MAX,
            'sequence' => $this->id & self::SEQN_MAX,
            'datetime' => new \DateTime(sprintf(
                '@%d.%06d',
                intdiv(static::$epoch + $this->time, 1_000),
                ((static::$epoch + $this->time) % 1_000) * 1_000,
            )),
            default => throw new \Error('Undefined property: ' . static::class . '::$' . $name),
        };
    }

    public function __toString() : string
    {
        return (string)$this->id;
    }

    public static function reset() : void
    {
        static::$epoch = 0;
        static::$time  = -1;
        static::$node  = 0;
        static::$seqn  = 0;
        static::$timer = null;
    }

    public static function epoch(int $time) : void
    {
        static::$epoch = $time * 1_000;
        static::$time  = -1;
        static::$seqn  = 0;
        static::$timer = new Timer(Time::from_seconds($time));
    }

    public static function timer(?Timer $timer) : void
    {
        static::$time  = -1;
        static::$seqn  = 0;
        static::$timer = $timer;
    }

    public static function node(int $node) : void
    {
        if ($node < 0 || $node > self::NODE_MAX)
        {
            throw new \DomainException('Snowflake node must be between 0 and ' . self::NODE_MAX);
        }

        static::$node = $node;
    }

    public static function create() : static
    {
        return new static(static::generate());
    }

    public static function generate() : int
    {
        static::$timer ??= new Timer(new Time(0));

        while (true)
        {
            $time = (int)static::$timer->elapsed_time->milliseconds;

            if ($time === static::$time)
            {
                if (static::$seqn === self::SEQN_MAX)
                {
                    asleep(0.001);
                    continue;
                }

                static::$seqn++;
            }
            else
            {
                static::$time = $time;
                static::$seqn = 0;
            }

            return (static::$time << self::TIME_POS)
                   | (static::$node << self::NODE_POS)
                   | static::$seqn;
        }
    }
}
