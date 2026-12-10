<?php

declare(strict_types=1);

namespace App\Receipts\Application;

final readonly class UserList
{
    public function __construct(
        public string $id,
        public string $name,
    ) {
    }
}
