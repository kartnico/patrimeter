<?php

declare(strict_types=1);

namespace Patrimeter\Command;

use Patrimeter\Http\PublicUrl;
use Patrimeter\Security\Admin\AdminAccounts;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Setup code of the admin wizard (/installation), printed on the server's console only, never in a log: whoever reads
 * it can run the server's console. A new code replaces the previous one and is valid 24 hours. --hint, for the
 * container's entrypoint (whose output is its log): no code, only the command that prints one, while no admin exists.
 */
#[AsCommand(name: 'app:admin:setup-code', description: 'Affiche un code d\'installation pour créer le compte d\'administration (/installation).')]
final class AdminSetupCodeCommand extends Command
{
    public function __construct(
        private readonly AdminAccounts $accounts,
        private readonly PublicUrl $publicUrl,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addOption('hint', null, InputOption::VALUE_NONE, 'Sans code : rappeler seulement la commande à lancer, tant que le compte d\'administration n\'existe pas (journal du conteneur)');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($input->getOption('hint') === true) {
            if (!$this->accounts->exists()) {
                $io->writeln('Patrimeter : aucun compte d\'administration. Affichez un code d\'installation avec « docker compose exec app patrimeter-console app:admin:setup-code », puis ouvrez ' . $this->publicUrl->generate('app_setup') . '.');
            }

            return Command::SUCCESS;
        }
        $code = $this->accounts->issueSetupCode();
        if ($code === null) {
            $io->note('Le compte d\'administration existe déjà : connectez-vous sur /admin. Pour le recréer : app:admin:reset.');

            return Command::SUCCESS;
        }
        $io->writeln([
            '',
            'Patrimeter : code d\'installation du compte d\'administration (valable 24 heures)',
            '',
            '    ' . $code,
            '',
            'Ouvrez ' . $this->publicUrl->generate('app_setup') . ' et saisissez ce code.',
            '',
        ]);

        return Command::SUCCESS;
    }
}
