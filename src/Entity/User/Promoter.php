<?php

namespace App\Entity\User;

use App\Mapping\Provider\PromoterMapProvider;
use App\Repository\User\PromoterRepository;
use AutoMapper\Attribute\MapProvider;
use Doctrine\ORM\Mapping as ORM;
use Kyzegs\DoctrineEncryptionBundle\Attribute\Encrypted;

/**
 * Promoter is the private data of a User needed to fund the Projects they own.
 * \
 * Sensitive data is encrypted before being stored on the database.
 */
#[MapProvider(PromoterMapProvider::class)]
#[ORM\Table(name: 'user_promoter')]
#[ORM\Entity(repositoryClass: PromoterRepository::class)]
class Promoter
{
    /**
     * Unidirectional on purpose: the inverse side of an one-to-one is queried every time an User is loaded.
     */
    #[ORM\Id]
    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    /**
     * Bank account number where the funds are to be received, in electronic format.
     */
    #[ORM\Column(type: 'text', nullable: true)]
    #[Encrypted()]
    private ?string $iban = null;

    /**
     * @var array<int, array{type: string, value: string, preferred: bool}>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    #[Encrypted(format: Encrypted::FORMAT_JSON)]
    private ?array $contacts = null;

    /**
     * Version of the promoter terms last accepted.
     */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $termsVersion = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $termsAcceptedAt = null;

    /**
     * Key of the bank certificate in the private storage. Must never be disclosed.
     */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $bankCertificateKey = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $bankCertificateUploadedAt = null;

    public static function for(User $user): Promoter
    {
        $promoter = new Promoter();
        $promoter->user = $user;

        return $promoter;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getIban(): ?string
    {
        return $this->iban;
    }

    public function setIban(?string $iban): static
    {
        $this->iban = $iban === null ? null : \strtoupper(\preg_replace('/\s+/', '', $iban));

        return $this;
    }

    /**
     * @return array<int, array{type: string, value: string, preferred: bool}>|null
     */
    public function getContacts(): ?array
    {
        return $this->contacts;
    }

    /**
     * @param array<int, array{type: string, value: string, preferred: bool}>|null $contacts
     */
    public function setContacts(?array $contacts): static
    {
        $this->contacts = $contacts;

        return $this;
    }

    public function getTermsVersion(): ?string
    {
        return $this->termsVersion;
    }

    /**
     * Accepts the given version of the terms. Accepting the same version again keeps the original date.
     */
    public function setTermsVersion(?string $termsVersion): static
    {
        if ($termsVersion !== $this->termsVersion) {
            $this->termsAcceptedAt = $termsVersion === null ? null : new \DateTimeImmutable();
        }

        $this->termsVersion = $termsVersion;

        return $this;
    }

    public function getTermsAcceptedAt(): ?\DateTimeImmutable
    {
        return $this->termsAcceptedAt;
    }

    public function getBankCertificateKey(): ?string
    {
        return $this->bankCertificateKey;
    }

    public function setBankCertificateKey(string $bankCertificateKey): static
    {
        $this->bankCertificateKey = $bankCertificateKey;
        $this->bankCertificateUploadedAt = new \DateTimeImmutable();

        return $this;
    }

    public function getBankCertificateUploadedAt(): ?\DateTimeImmutable
    {
        return $this->bankCertificateUploadedAt;
    }
}
