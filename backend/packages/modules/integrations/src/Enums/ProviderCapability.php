<?php

declare(strict_types=1);

namespace Ibiz\Modules\Integrations\Enums;

/**
 * The vocabulary of provider capabilities (plan §3.4). A provider definition
 * advertises which of these it supports; the UI and device `mode` validation
 * read it. Single source of truth for the `capabilities` field.
 */
enum ProviderCapability: string
{
    case Push = 'push';
    case Pull = 'pull';
    case Employees = 'employees';
    case Biometrics = 'biometrics';
    case Commands = 'commands';
    case Health = 'health';
    case Probe = 'probe';
}
