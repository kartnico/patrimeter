<?php

declare(strict_types=1);

namespace Patrimeter\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Patrimeter\Domain\UserId;

final class PortfolioReset
{
    public function __construct(private readonly Connection $connection) {}

    public function erase(UserId $owner): void
    {
        $this->connection->transactional(function () use ($owner): void {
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
        });
    }
}
