<?php

namespace App\Entity\User;

enum PromoterContactType: string
{
    case Email = 'email';

    case Phone = 'phone';

    /**
     * Any other means of contact, as free-form text.
     */
    case Text = 'text';
}
