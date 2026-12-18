<?php

namespace App\Entity;

use App\Repository\CrmProjectPaymentRepository;
use App\Traits\DateStorageTrait;
use DateTime;
use DateTimeInterface;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'crm_project_payments')]
#[ORM\Entity(repositoryClass: CrmProjectPaymentRepository::class)]
#[ORM\HasLifecycleCallbacks]
class CrmProjectPayment
{
    use DateStorageTrait;

    public const KIND_SUBSCRIPTION = 'subscription';

    public const KIND_DEVELOPMENT = 'development';

    /** @var list<string> */
    public const KINDS = [self::KIND_SUBSCRIPTION, self::KIND_DEVELOPMENT];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $id = 0;

    #[ORM\ManyToOne(targetEntity: CrmProject::class, inversedBy: 'payments')]
    #[ORM\JoinColumn(name: 'project_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?CrmProject $project = null;

    #[ORM\Column(type: 'string', length: 32)]
    private string $kind = self::KIND_SUBSCRIPTION;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)]
    private string $amount = '0.00';

    #[ORM\Column(type: 'date')]
    private DateTimeInterface $paidAt;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note = null;

    /** For subscription payments: period covered until this date. */
    #[ORM\Column(type: 'date', nullable: true)]
    private ?DateTimeInterface $coversUntil = null;

    #[ORM\Column(type: 'datetime')]
    public DateTime $createdAt;

    #[ORM\Column(type: 'datetime')]
    public DateTime $updatedAt;

    public function __construct()
    {
        $this->paidAt = new DateTime('today');
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getProject(): ?CrmProject
    {
        return $this->project;
    }

    public function setProject(?CrmProject $project): void
    {
        $this->project = $project;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function setKind(string $kind): void
    {
        $this->kind = in_array($kind, self::KINDS, true) ? $kind : self::KIND_SUBSCRIPTION;
    }

    public function getAmount(): float
    {
        return (float) $this->amount;
    }

    public function setAmount(float|string $amount): void
    {
        $this->amount = number_format(max(0.0, (float) $amount), 2, '.', '');
    }

    public function getPaidAt(): DateTimeInterface
    {
        return $this->paidAt;
    }

    public function setPaidAt(DateTimeInterface $paidAt): void
    {
        $this->paidAt = $paidAt;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): void
    {
        $note = $note !== null ? trim($note) : null;
        $this->note = $note !== '' ? $note : null;
    }

    public function getCoversUntil(): ?DateTimeInterface
    {
        return $this->coversUntil;
    }

    public function setCoversUntil(?DateTimeInterface $coversUntil): void
    {
        $this->coversUntil = $coversUntil;
    }

    public function getKindLabel(): string
    {
        return $this->kind === self::KIND_DEVELOPMENT ? 'Розробка' : 'Підписка';
    }
}
