<?php

namespace App\Enums;

/**
 * Levenscyclus van een Claude Code-opdracht: Started → Finished | Failed | TimedOut | Abandoned. Een opdracht die een
 * agent aanvraagt begint met Requested en wordt door de kernel Started (of Abandoned als niemand hem oppakt).
 */
enum DispatchEventLabel: string
{
    case Requested = 'Requested';
    case Started = 'Started';
    case Finished = 'Finished';
    case Failed = 'Failed';
    case TimedOut = 'TimedOut';
    case Abandoned = 'Abandoned';

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Requested, self::Started];
    }

    /**
     * Labels die de kernel via de API mag zetten.
     *
     * @return list<self>
     */
    public static function reportable(): array
    {
        return [self::Finished, self::Failed, self::TimedOut];
    }

    public function canFollow(?self $previous): bool
    {
        return match ($this) {
            self::Requested => $previous === null,
            self::Started => $previous === null || $previous === self::Requested,
            self::Finished, self::Failed, self::TimedOut => $previous === self::Started,
            self::Abandoned => $previous === self::Started || $previous === self::Requested,
        };
    }
}
