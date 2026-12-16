<?php

namespace IPE\Installer;

/**
 * The variables with the compiler flags (like CFLAGS, CXXFLAGS, EXTRA_CFLAGS, LDFLAGS).
 *
 * Instances are immutable: the with... methods return a modified copy.
 */
final class CompilerFlags
{
    /**
     * @var array<non-empty-string, \IPE\Installer\CompilerFlags\Value>
     */
    private $values = [];

    /**
     * @param array<non-empty-string, \IPE\Installer\CompilerFlags\Value|string> $values the keys are the names of the variables
     */
    public function __construct(array $values = [])
    {
        foreach ($values as $name => $value) {
            $this->values[$name] = $value instanceof CompilerFlags\Value ? $value : new CompilerFlags\Value([$value]);
        }
    }

    /**
     * @param non-empty-string $name the name of the variable (for example CFLAGS)
     *
     * @return \IPE\Installer\CompilerFlags\Value empty if the variable is not set
     */
    public function get($name)
    {
        return isset($this->values[$name]) ? $this->values[$name] : new CompilerFlags\Value();
    }

    /**
     * The flags of $other come after ours, so they win.
     *
     * @return self
     */
    public function withAppended(self $other)
    {
        $result = clone $this;
        foreach ($other->values as $name => $value) {
            $result->values[$name] = $result->get($name)->withAppended($value);
        }

        return $result;
    }

    /**
     * Append the flags that the user set in the environment variables (they come last, so they win).
     *
     * @return self
     */
    public function withUserFlags()
    {
        $result = clone $this;
        foreach ($this->values as $name => $value) {
            $userFlags = getenv($name);
            if ($userFlags !== false) {
                $result->values[$name] = $value->withAppended([$userFlags]);
            }
        }

        return $result;
    }

    /**
     * @return array<non-empty-string, string> without the empty variables
     */
    public function toEnvironment()
    {
        $result = [];
        foreach ($this->values as $name => $value) {
            if (!$value->isEmpty()) {
                $result[$name] = (string) $value;
            }
        }

        return $result;
    }
}
