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
 * Lost admin password or authenticator app: deletes the admin account (its sessions end), then prints a new setup
 * code to create it again with the wizard. The users and their data are not touched.
 */
#[AsCommand(name: 'app:admin:reset', description: 'Supprime le compte d\'administration et affiche un nouveau code d\'installation.')]
final class AdminResetCommand extends Command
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
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Confirmer sans question');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($input->getOption('force') !== true && !$io->confirm('Supprimer le compte d\'administration ? Les utilisateurs et leurs données restent intacts.', false)) {
            $io->note('Rien n\'a été modifié.');

            return Command::SUCCESS;
        }
        $this->accounts->reset();
        $code = (string) $this->accounts->issueSetupCode();
        $io->success('Compte d\'administration supprimé.');
        $io->writeln(['Nouveau code d\'installation (valable 24 heures) :', '', '    ' . $code, '', 'Ouvrez ' . $this->publicUrl->generate('app_setup') . ' et saisissez ce code.']);

        return Command::SUCCESS;
    }
}
