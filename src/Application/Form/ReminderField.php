<?php

declare(strict_types=1);

namespace Patrimeter\Application\Form;

use Patrimeter\Domain\ReminderKind;
use Patrimeter\Domain\ReminderRhythm;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

/** "Rappel de saisie" of My account: never, or a rhythm (ReminderRhythm) told in everyday words. */
final class ReminderField
{
    public const string NEVER = 'never';
    /** Shown first to a user without any reminder: the 25th, the first Monday, every Monday, at nine. */
    private const int DEFAULT_DATE = 25;
    private const int DEFAULT_HOUR = 9;

    /**
     * What the form shows: the rhythm chosen, a common one for the answers it does not give, the choices, and the day of the
     * next reminder.
     *
     * @return array{kind: string, date: int|string, rank: int|string, weekday: int, hour: int, dates: list<int>, ranks: array<int|string, TranslatableMessage>, weekdays: array<int, TranslatableMessage>, hours: list<int>, next: ?array{weekday: TranslatableMessage, date: string}}
     */
    public static function view(?ReminderRhythm $rhythm, ?\DateTimeImmutable $next): array
    {
        $rank = static fn(ReminderKind $kind, int $default): int|string => $rhythm?->kind === $kind ? $rhythm->rank ?? ReminderRhythm::LAST : $default;

        return [
            'kind' => $rhythm->kind->value ?? self::NEVER,
            'date' => $rank(ReminderKind::Date, self::DEFAULT_DATE),
            'rank' => $rank(ReminderKind::Weekday, 1),
            'weekday' => $rhythm === null || $rhythm->kind === ReminderKind::Date ? 1 : $rhythm->weekday,
            'hour' => $rhythm->hour ?? self::DEFAULT_HOUR,
            'dates' => range(1, 28),
            'ranks' => self::ranks(),
            'weekdays' => self::weekdays(),
            'hours' => range(ReminderRhythm::FIRST_HOUR, ReminderRhythm::LAST_HOUR),
            'next' => $next === null ? null : ['weekday' => self::weekdays()[(int) $next->format('N')], 'date' => $next->format('Y-m-d')],
        ];
    }

    /**
     * What the form sends: a rhythm, or none for "never"; not valid if it says anything else.
     *
     * @param array<mixed> $input
     *
     * @return array{rhythm: ?ReminderRhythm, valid: bool}
     */
    public static function read(array $input): array
    {
        $sent = static fn(string $field): string => is_string($input[$field] ?? null) ? $input[$field] : '';
        if ($sent('rhythm') === self::NEVER) {
            return ['rhythm' => null, 'valid' => true];
        }
        $rhythm = ReminderRhythm::tryFrom(match (ReminderKind::tryFrom($sent('rhythm'))) {
            ReminderKind::Date => 'date:' . $sent('date'),
            ReminderKind::Weekday => 'weekday:' . $sent('rank') . ':' . $sent('weekday'),
            ReminderKind::Week => 'week:' . $sent('weekday'),
            null => '',
        }, ctype_digit($sent('hour')) ? (int) $sent('hour') : 0);

        return ['rhythm' => $rhythm, 'valid' => $rhythm !== null];
    }

    /** The rhythm in a sentence: "le 25 de chaque mois", "le 1er lundi de chaque mois", "tous les lundis". */
    public static function when(ReminderRhythm $rhythm): TranslatableMessage
    {
        return match ($rhythm->kind) {
            ReminderKind::Date => match ($rhythm->rank) {
                null => t('le dernier jour de chaque mois'),
                1 => t('le 1er de chaque mois'),
                default => t('le %day% de chaque mois', ['%day%' => $rhythm->rank]),
            },
            ReminderKind::Weekday => t('le %rank% %weekday% de chaque mois', ['%rank%' => self::ranks()[$rhythm->rank ?? ReminderRhythm::LAST], '%weekday%' => self::weekdays()[$rhythm->weekday]]),
            ReminderKind::Week => match ($rhythm->weekday) {
                1 => t('tous les lundis'),
                2 => t('tous les mardis'),
                3 => t('tous les mercredis'),
                4 => t('tous les jeudis'),
                5 => t('tous les vendredis'),
                6 => t('tous les samedis'),
                default => t('tous les dimanches'),
            },
        };
    }

    /** @return array<int, TranslatableMessage> from 1 (Monday) to 7 */
    private static function weekdays(): array
    {
        return [1 => t('lundi'), t('mardi'), t('mercredi'), t('jeudi'), t('vendredi'), t('samedi'), t('dimanche')];
    }

    /** @return array<int|string, TranslatableMessage> */
    private static function ranks(): array
    {
        return [1 => t('1er'), 2 => t('2e'), 3 => t('3e'), 4 => t('4e'), ReminderRhythm::LAST => t('dernier')];
    }
}
