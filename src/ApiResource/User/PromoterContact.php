<?php

namespace App\ApiResource\User;

use App\Entity\User\PromoterContactType;
use Symfony\Component\Validator\Constraints as Assert;

class PromoterContact
{
    /**
     * The means of contact.
     */
    #[Assert\NotNull()]
    public ?PromoterContactType $type = null;

    /**
     * The email address, phone number or free-form text to reach the Promoter.
     */
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    #[Assert\When(
        expression: 'this.type and this.type.value === "email"',
        constraints: [new Assert\Email()],
    )]
    public ?string $value = null;

    /**
     * Is this the contact that the Promoter prefers to be reached at?
     */
    public bool $preferred = false;
}
