<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Patrimeter\Domain\UserId;

final class PortfolioReset
{
    public function __construct(private readonly Connection $connection) {}

    /**
     * Erases the portfolio data of the owner; $alongside (the journal entry) runs in the same transaction, so that a
     * failure of either keeps everything as it was.
     *
     * @param \Closure(): void $alongside
     */
    public function erase(UserId $owner, \Closure $alongside): void
    {
        $this->connection->transactional(function () use ($owner, $alongside): void {
            // Statements and ownership shares cascade from accounts; budget lines cascade from categories.
            $this->connection->executeStatement('DELETE FROM approximate_statements WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM accounts WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM budget_categories WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM budget_households WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM budget_months WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM carbure_links WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM custom_indicators WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM entry_reminders WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM family_members WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM game_stars WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM game_settings WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM savings_goals WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM simulation_scenarios WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM projection_scenarios WHERE user_id = ?', [$owner->value]);
            $this->connection->executeStatement('DELETE FROM credit_scenarios WHERE user_id = ?', [$owner->value]);
            $alongside();
        });
    }
}
