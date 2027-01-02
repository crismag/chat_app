<?php

declare(strict_types=1);

namespace Chat\Auth;

interface GoogleVerifier
{
    /** @throws GoogleRefused */
    public function verify(string $credential): GoogleIdentity;
}
