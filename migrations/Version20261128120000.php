<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * New account types, each with its usual level (the user may choose another one):
 * - emergency savings: Livret jeune, cash; loans: student loan, personal or family loan;
 * - guaranteed fund: capitalisation contract;
 * - shares: PEAC, company retirement plan (PERECO, PERO), free shares, stock options and BSPCE;
 * - real estate (property types, with share and loans): land, parking space or garage, commercial premises or offices,
 *   OPCI, bare ownership;
 * - alternative: shares of an unlisted company (one's own business, holding), shareholder current account, private
 *   equity funds (FCPR, FCPI, FIP).
 */
final class Version20261128120000 extends AbstractMigration
{
    private const string CODES = "'livret_jeune', 'especes', 'contrat_capitalisation', 'peac', 'per_entreprise',
        'actions_salarie', 'terrain', 'parking', 'local_pro', 'opci', 'nue_propriete', 'parts_societe',
        'compte_courant_associe', 'capital_investissement', 'pret_etudiant', 'pret_personnel'";

    #[\Override]
    public function getDescription(): string
    {
        return 'Types parts de société, compte courant d\'associé, capital-investissement, livret jeune, terrain…';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            INSERT INTO account_types (code, label, default_level, nature, position) VALUES
                ('especes',                'Espèces',                                            'precaution',  'asset',      35),
                ('livret_jeune',           'Livret jeune',                                       'precaution',  'asset',      45),
                ('contrat_capitalisation', 'Contrat de capitalisation',                          'fonds_euros', 'asset',      95),
                ('peac',                   'PEAC (plan d''épargne avenir climat)',               'actions',     'asset',     115),
                ('per_entreprise',         'PER d''entreprise (PERECO, PERO)',                   'actions',     'asset',     151),
                ('actions_salarie',        'Actions gratuites, stock-options, BSPCE',            'actions',     'asset',     152),
                ('terrain',                'Terrain',                                            'immobilier',  'asset',     171),
                ('parking',                'Parking, garage ou box',                             'immobilier',  'asset',     172),
                ('local_pro',              'Local commercial ou bureaux',                        'immobilier',  'asset',     173),
                ('opci',                   'OPCI',                                               'immobilier',  'asset',     181),
                ('nue_propriete',          'Nue-propriété (démembrement)',                       'immobilier',  'asset',     182),
                ('parts_societe',          'Parts de société non cotée (entreprise, holding)',   'exotique',    'asset',     215),
                ('compte_courant_associe', 'Compte courant d''associé',                          'exotique',    'asset',     216),
                ('capital_investissement', 'Capital-investissement (FCPR, FCPI, FIP)',           'exotique',    'asset',     217),
                ('pret_etudiant',          'Prêt étudiant',                                      'precaution',  'liability', 272),
                ('pret_personnel',         'Prêt personnel ou familial',                         'precaution',  'liability', 274)
            SQL);
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        // Refused by the foreign keys while an account still uses one of these types.
        $this->addSql('DELETE FROM account_types WHERE code IN (' . self::CODES . ')');
    }
}
