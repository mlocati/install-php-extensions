<?php

namespace IPE\Extension;

/**
 * Interface for extensions that can only be asked with their Composer package name, since a shorter name would be ambiguous.
 *
 * Their handle must be the Composer package name.
 */
interface RequiresComposerName extends AvailableAsComposerPackage
{
}
