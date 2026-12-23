<?php

namespace IPE\Extension;

/**
 * Interface for extensions whose vendor requires credentials to download the binary.
 */
interface RequiresBinaryArchiveCredentials extends AvailableAsBinary
{
    /**
     * Get the HTTP headers containing the credentials.
     *
     * @throws \IPE\Exception\UnsupportedExtension if the user didn't provide the credentials
     *
     * @return non-empty-array<non-empty-string, non-empty-string> the keys are the names of the headers
     */
    public function getBinaryArchiveHeaders();
}
