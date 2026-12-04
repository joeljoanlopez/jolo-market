<?php

declare(strict_types=1);

namespace App\Recipes\Application;

/**
 * Why a user can see a recipe (PD-137, PD-139). A recipient who is also a member of a linked list
 * is a recipient, so they can still stop following it.
 */
enum RecipeRole: string
{
    case Owner = 'owner';
    case Recipient = 'recipient';
    case ListMember = 'list';
}
