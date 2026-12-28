<?php

declare(strict_types=1);

namespace Patrimeter\Application;

use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

/**
 * What a user adds, in everyday words: the tiles of the page "Ajouter", each with the few account types that belong to
 * it. The value is the one of the address (?famille=). Properties have their own form, with their loans; "Autre" shows
 * every type, with the level and the nature to choose.
 */
enum AccountKind: string
{
    case Current = 'courant';
    case Savings = 'livret';
    case LifeInsurance = 'assurance-vie';
    case Securities = 'bourse';
    case Retirement = 'retraite';
    case Crypto = 'crypto';
    case Property = 'bien';
    case PropertyFund = 'scpi';
    case Loan = 'credit';
    case Valuables = 'objets';
    case Business = 'entreprise';
    case Other = 'autre';

    /** Kind of an account type; "Autre" for a type that belongs to no other. */
    public static function of(string $code): self
    {
        foreach (self::cases() as $kind) {
            if (in_array($code, $kind->types(), true)) {
                return $kind;
            }
        }

        return self::Other;
    }

    public function label(): TranslatableMessage
    {
        return match ($this) {
            self::Current => t('Compte courant'),
            self::Savings => t('Livret'),
            self::LifeInsurance => t('Assurance-vie'),
            self::Securities => t('PEA, compte-titres'),
            self::Retirement => t('PER, épargne salariale'),
            self::Crypto => t('Crypto'),
            self::Property => t('Bien immobilier'),
            self::PropertyFund => t('SCPI'),
            self::Loan => t('Crédit'),
            self::Valuables => t('Or, objets de valeur'),
            self::Business => t('Entreprise'),
            self::Other => t('Autre'),
        };
    }

    /** A few examples, to find the right tile without knowing its vocabulary. */
    public function examples(): TranslatableMessage
    {
        return match ($this) {
            self::Current => t('compte joint, espèces'),
            self::Savings => t('Livret A, LDDS, LEP, PEL…'),
            self::LifeInsurance => t('fonds euros, unités de compte'),
            self::Securities => t('actions, ETF, gestion pilotée'),
            self::Retirement => t('retraite, PEE, PERCO, actions gratuites'),
            self::Crypto => t('bitcoin, ether…'),
            self::Property => t('résidence, location, parking…'),
            self::PropertyFund => t('OPCI, foncières cotées'),
            self::Loan => t('immobilier, consommation, étudiant…'),
            self::Valuables => t('métaux, bijoux, voiture, art'),
            self::Business => t('parts de société, crowdfunding'),
            self::Other => t('tous les types, niveau au choix'),
        };
    }

    /** Name of its icon (Twig\Icons). */
    public function icon(): string
    {
        return match ($this) {
            self::Current => 'card',
            self::Savings => 'savings',
            self::LifeInsurance => 'umbrella',
            self::Securities => 'chart',
            self::Retirement => 'hourglass',
            self::Crypto => 'crypto',
            self::Property => 'property',
            self::PropertyFund => 'building',
            self::Loan => 'percent',
            self::Valuables => 'gem',
            self::Business => 'briefcase',
            self::Other => 'more',
        };
    }

    /**
     * Codes of its account types, the most common first (table account_types); none for "Autre".
     *
     * @return list<string>
     */
    public function types(): array
    {
        return match ($this) {
            self::Current => ['compte_courant', 'especes'],
            self::Savings => ['livret_a', 'ldds', 'lep', 'livret_jeune', 'pel_cel', 'livret_bancaire'],
            self::LifeInsurance => ['fonds_euros', 'av_uc', 'contrat_capitalisation'],
            self::Securities => ['pea', 'cto', 'gestion_pilotee', 'peac'],
            self::Retirement => ['per', 'per_entreprise', 'epargne_salariale', 'actions_salarie'],
            self::Crypto => ['crypto'],
            self::Property => ['residence_principale', 'residence_secondaire', 'location_nue', 'lmnp', 'parking', 'terrain', 'local_pro', 'sci', 'nue_propriete'],
            self::PropertyFund => ['scpi', 'opci', 'siic'],
            self::Loan => ['credit_immo_rp', 'credit_immo_locatif', 'credit_immo_rs', 'credit_conso', 'pret_etudiant', 'pret_personnel'],
            self::Valuables => ['or', 'argent_metal', 'autres_metaux', 'bijoux', 'montres', 'art_collection', 'vins', 'voiture', 'moto'],
            self::Business => ['parts_societe', 'compte_courant_associe', 'capital_investissement', 'crowdfunding', 'gfi'],
            self::Other => [],
        };
    }

    /** Other words that lead to a type, for the search of the page: none when its label and the one of its kind say enough. */
    public static function words(string $code): ?TranslatableMessage
    {
        return match ($code) {
            'compte_courant' => t('banque, carte, compte joint'),
            'especes' => t('liquide, billets'),
            'livret_a', 'livret_jeune' => t('épargne'),
            'ldds' => t('épargne, développement durable et solidaire'),
            'lep' => t('épargne populaire'),
            'livret_bancaire' => t('super livret, CAT, épargne'),
            'pel_cel' => t('plan épargne logement, compte épargne logement'),
            'pea', 'cto', 'gestion_pilotee' => t('bourse, courtier, titres, actions, ETF'),
            'per', 'per_entreprise' => t('retraite, PERCO'),
            'epargne_salariale' => t('participation, intéressement, entreprise'),
            'crypto' => t('bitcoin, ether…'),
            'residence_principale' => t('maison, appartement, logement'),
            'residence_secondaire' => t('maison, appartement, vacances'),
            'location_nue' => t('maison, appartement, studio, locataire, loyer'),
            'lmnp' => t('location meublée, appartement, studio, locataire, loyer'),
            'sci' => t('société civile immobilière'),
            'scpi', 'opci' => t('pierre papier, fonds immobilier'),
            'credit_immo_rp', 'credit_immo_rs', 'credit_immo_locatif' => t('prêt, emprunt, maison, appartement, PTZ'),
            'credit_conso' => t('prêt, emprunt, auto, travaux'),
            'pret_etudiant', 'pret_personnel' => t('emprunt, dette'),
            'or', 'argent_metal' => t('lingots, pièces'),
            'art_collection' => t('tableaux, antiquités'),
            'vins' => t('cave, bouteilles'),
            'voiture', 'moto' => t('véhicule, auto, scooter'),
            'parts_societe' => t('SARL, SAS, associé'),
            'capital_investissement' => t('private equity, start-up'),
            'crowdfunding' => t('financement participatif, prêts participatifs'),
            'gfi' => t('forêt, vigne'),
            default => null,
        };
    }

    /** Label of a type where a user chooses it: a home is not named after "la valeur du bien". */
    public static function labelOf(string $code, string $label): string
    {
        return $code === 'residence_principale' ? self::nameOf($label) : $label;
    }

    /** Name given to an account of a type when the user types none: its label, without what it says in brackets. */
    public static function nameOf(string $label): string
    {
        return preg_replace('/ \([^)]*\)$/u', '', $label) ?? $label;
    }

    /**
     * The account types of this kind, in its order.
     *
     * @param list<array{id: int, code: string, label: string, default_level: string, nature: string}> $all
     *
     * @return list<array{id: int, code: string, label: string, default_level: string, nature: string}>
     */
    public function among(array $all): array
    {
        $byCode = array_column($all, null, 'code');
        $types = [];
        foreach ($this->types() as $code) {
            if (isset($byCode[$code])) {
                $types[] = $byCode[$code];
            }
        }

        return $types;
    }

    /** Added with its value, the user's part and its loans, on the page of the properties. */
    public function isProperty(): bool
    {
        return $this === self::Property || $this === self::PropertyFund;
    }
}
