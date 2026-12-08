<?php

declare(strict_types=1);

namespace Ibiz\Modules\IntegrationZkteco\Enums;

/**
 * ZKTeco unified-template / comparison-photo biometric `Type` indices
 * (protocol Appendix 10), plus a mapping to the integrations module's
 * normalized modality vocabulary.
 */
enum ZktecoBiometricType: int
{
    case Common = 0;
    case Fingerprint = 1;
    case Face = 2;
    case Voiceprint = 3;
    case Iris = 4;
    case Retina = 5;
    case Palmprint = 6;
    case FingerVein = 7;
    case Palm = 8;
    case VisibleLightFace = 9;
    case VisibleLightPalm = 10;

    /** Map a raw Type index to a stored modality (fingerprint|face|other). */
    public static function modalityFor(int $type): string
    {
        return match ($type) {
            self::Fingerprint->value, self::FingerVein->value, self::Palmprint->value => 'fingerprint',
            self::Face->value, self::VisibleLightFace->value => 'face',
            default => 'other',
        };
    }
}
