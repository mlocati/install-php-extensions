<?php

namespace IPE\Extension;

/**
 * Interface for extensions whose system packages don't install everything they need (for example the optional modules of a library).
 */
interface RequiresSystemDependenciesWithSystemPackage
{
    /**
     * Get the handles of the libraries (see the classes in the IPE\SystemDependencies namespace) to be installed together with the system package of the extension.
     * Only the packages that the libraries need at runtime are installed.
     *
     * @return list<non-empty-string>
     */
    public function getSystemDependenciesWithSystemPackage();
}
