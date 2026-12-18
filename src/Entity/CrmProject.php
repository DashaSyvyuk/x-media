<?php

namespace App\Entity;

use App\Repository\CrmProjectRepository;
use App\Traits\DateStorageTrait;
use DateTime;
use DateTimeInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'crm_projects')]
#[ORM\Entity(repositoryClass: CrmProjectRepository::class)]
#[ORM\HasLifecycleCallbacks]
class CrmProject
{
    use DateStorageTrait;

    public const SUBSCRIPTION_OK = 'ok';

    public const SUBSCRIPTION_DUE_SOON = 'due_soon';

    public const SUBSCRIPTION_OVERDUE = 'overdue';

    public const SUBSCRIPTION_UNSET = 'unset';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $id = 0;

    #[ORM\Column(type: 'string', length: 255)]
    private string $title = '';

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $clientName = null;

    #[ORM\Column(type: 'string', length: 500, nullable: true)]
    private ?string $url = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: 'date', nullable: true)]
    private ?DateTimeInterface $hostedUntil = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, options: ['default' => 0])]
    private string $subscriptionAmount = '0.00';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, options: ['default' => 0])]
    private string $developmentPrice = '0.00';

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private bool $isActive = true;

    /** @var Collection<int, CrmProjectCredential> */
    #[ORM\OneToMany(
        mappedBy: 'project',
        targetEntity: CrmProjectCredential::class,
        cascade: ['all'],
        orphanRemoval: true,
    )]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    private Collection $credentials;

    /** @var Collection<int, CrmProjectPayment> */
    #[ORM\OneToMany(mappedBy: 'project', targetEntity: CrmProjectPayment::class, cascade: ['all'], orphanRemoval: true)]
    #[ORM\OrderBy(['paidAt' => 'DESC', 'id' => 'DESC'])]
    private Collection $payments;

    #[ORM\Column(type: 'datetime')]
    public DateTime $createdAt;

    #[ORM\Column(type: 'datetime')]
    public DateTime $updatedAt;

    public function __construct()
    {
        $this->credentials = new ArrayCollection();
        $this->payments = new ArrayCollection();
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = trim($title);
    }

    public function getClientName(): ?string
    {
        return $this->clientName;
    }

    public function setClientName(?string $clientName): void
    {
        $clientName = $clientName !== null ? trim($clientName) : null;
        $this->clientName = $clientName !== '' ? $clientName : null;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): void
    {
        $url = $url !== null ? trim($url) : null;
        $this->url = $url !== '' ? $url : null;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): void
    {
        $notes = $notes !== null ? trim($notes) : null;
        $this->notes = $notes !== '' ? $notes : null;
    }

    public function getHostedUntil(): ?DateTimeInterface
    {
        return $this->hostedUntil;
    }

    public function setHostedUntil(?DateTimeInterface $hostedUntil): void
    {
        $this->hostedUntil = $hostedUntil;
    }

    public function getSubscriptionAmount(): float
    {
        return (float) $this->subscriptionAmount;
    }

    public function setSubscriptionAmount(float|string $subscriptionAmount): void
    {
        $this->subscriptionAmount = number_format(max(0.0, (float) $subscriptionAmount), 2, '.', '');
    }

    public function getDevelopmentPrice(): float
    {
        return (float) $this->developmentPrice;
    }

    public function setDevelopmentPrice(float|string $developmentPrice): void
    {
        $this->developmentPrice = number_format(max(0.0, (float) $developmentPrice), 2, '.', '');
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): void
    {
        $this->isActive = $isActive;
    }

    /**
     * @return Collection<int, CrmProjectCredential>
     */
    public function getCredentials(): Collection
    {
        return $this->credentials;
    }

    /**
     * @return Collection<int, CrmProjectPayment>
     */
    public function getPayments(): Collection
    {
        return $this->payments;
    }

    public function getDevelopmentPaidTotal(): float
    {
        $total = 0.0;
        foreach ($this->payments as $payment) {
            if ($payment->getKind() === CrmProjectPayment::KIND_DEVELOPMENT) {
                $total += $payment->getAmount();
            }
        }

        return $total;
    }

    public function getDevelopmentRemaining(): float
    {
        return max(0.0, $this->getDevelopmentPrice() - $this->getDevelopmentPaidTotal());
    }

    public function getSubscriptionPaidTotal(): float
    {
        $total = 0.0;
        foreach ($this->payments as $payment) {
            if ($payment->getKind() === CrmProjectPayment::KIND_SUBSCRIPTION) {
                $total += $payment->getAmount();
            }
        }

        return $total;
    }

    /**
     * @return self::SUBSCRIPTION_*
     */
    public function getSubscriptionStatus(): string
    {
        if ($this->hostedUntil === null) {
            return self::SUBSCRIPTION_UNSET;
        }

        $today = new DateTime('today');
        $until = DateTime::createFromInterface($this->hostedUntil)->setTime(0, 0);

        if ($until < $today) {
            return self::SUBSCRIPTION_OVERDUE;
        }

        $soon = (clone $today)->modify('+14 days');
        if ($until <= $soon) {
            return self::SUBSCRIPTION_DUE_SOON;
        }

        return self::SUBSCRIPTION_OK;
    }

    public function getSubscriptionStatusLabel(): string
    {
        return match ($this->getSubscriptionStatus()) {
            self::SUBSCRIPTION_OK => 'Оплачено',
            self::SUBSCRIPTION_DUE_SOON => 'Скоро кінець',
            self::SUBSCRIPTION_OVERDUE => 'Прострочено',
            default => 'Не вказано',
        };
    }
}
