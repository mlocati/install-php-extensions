<?php

namespace IPE\Installer\CompilerFlags;

/**
 * The value of a variable like CFLAGS: the flags that come later win.
 *
 * Instances are immutable: the with... methods return a modified copy.
 */
final class Value
{
    /**
     * @var list<non-empty-string>
     */
    private $flags = [];

    /**
     * @param string[] $flags an item may contain more flags (for example "-include cstdint", or the value of an environment variable); empty items are ignored
     */
    public function __construct(array $flags = [])
    {
        foreach ($flags as $flag) {
            $flag = trim($flag);
            if ($flag !== '') {
                $this->flags[] = $flag;
            }
        }
    }

    /**
     * @return bool
     */
    public function isEmpty()
    {
        return $this->flags === [];
    }

    /**
     * @return list<non-empty-string>
     */
    public function getFlags()
    {
        return $this->flags;
    }

    /**
     * @param \IPE\Installer\CompilerFlags\Value|string[] $other the strings are handled like in the constructor
     *
     * @return self
     */
    public function withAppended($other)
    {
        if (!$other instanceof self) {
            $other = new self($other);
        }
        $result = clone $this;
        $result->flags = array_merge($this->flags, $other->flags);

        return $result;
    }

    /**
     * @return string
     */
    public function __toString()
    {
        return implode(' ', $this->flags);
    }
}
