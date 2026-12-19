<?php

namespace App\Entity;

use App\Repository\PlanningGoodRepository;
use App\Traits\DateStorageTrait;
use DateTime;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'planning_goods')]
#[ORM\Entity(repositoryClass: PlanningGoodRepository::class)]
#[ORM\HasLifecycleCallbacks]
class PlanningGood
{
    use DateStorageTrait;

    public const PAYER_ME = 'me';

    public const PAYER_SUPPLIER = 'supplier';

    /** @var list<string> */
    public const PAYERS = [self::PAYER_ME, self::PAYER_SUPPLIER];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer', options: ['unsigned' => true])]
    private int $id = 0;

    #[ORM\ManyToOne(targetEntity: PlanningGoodBatch::class, inversedBy: 'goods')]
    #[ORM\JoinColumn(name: 'planning_good_batch_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?PlanningGoodBatch $batch = null;

    #[ORM\ManyToOne(targetEntity: Warehouse::class)]
    #[ORM\JoinColumn(name: 'warehouse_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Warehouse $warehouse = null;

    #[ORM\Column(type: 'string', length: 255)]
    private string $name = '';

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2)]
    private string $purchasePrice = '0.00';

    #[ORM\Column(type: 'string', length: 16, options: ['default' => 'me'])]
    private string $purchasePaidBy = self::PAYER_ME;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, options: ['default' => 0])]
    private string $deliveryPrice = '0.00';

    #[ORM\Column(type: 'string', length: 16, options: ['default' => 'me'])]
    private string $deliveryPaidBy = self::PAYER_ME;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $salePrice = null;

    #[ORM\Column(type: 'decimal', precision: 12, scale: 2, options: ['default' => 0])]
    private string $supplierEarnings = '0.00';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $isSold = false;

    #[ORM\Column(type: 'datetime')]
    public DateTime $createdAt;

    #[ORM\Column(type: 'datetime')]
    public DateTime $updatedAt;

    public function getId(): int
    {
        return $this->id;
    }

    public function getBatch(): ?PlanningGoodBatch
    {
        return $this->batch;
    }

    public function setBatch(?PlanningGoodBatch $batch): void
    {
        $this->batch = $batch;
    }

    public function getWarehouse(): ?Warehouse
    {
        return $this->warehouse;
    }

    public function setWarehouse(?Warehouse $warehouse): void
    {
        $this->warehouse = $warehouse;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = trim($name);
    }

    public function getPurchasePrice(): float
    {
        return (float) $this->purchasePrice;
    }

    public function setPurchasePrice(float|string $purchasePrice): void
    {
        $this->purchasePrice = number_format((float) $purchasePrice, 2, '.', '');
    }

    public function getPurchasePaidBy(): string
    {
        return $this->purchasePaidBy;
    }

    public function setPurchasePaidBy(string $purchasePaidBy): void
    {
        $this->purchasePaidBy = in_array($purchasePaidBy, self::PAYERS, true)
            ? $purchasePaidBy
            : self::PAYER_ME;
    }

    public function isPurchasePaidByMe(): bool
    {
        return $this->purchasePaidBy === self::PAYER_ME;
    }

    public function getDeliveryPrice(): float
    {
        return (float) $this->deliveryPrice;
    }

    public function setDeliveryPrice(float|string $deliveryPrice): void
    {
        $this->deliveryPrice = number_format((float) $deliveryPrice, 2, '.', '');
    }

    public function getDeliveryPaidBy(): string
    {
        return $this->deliveryPaidBy;
    }

    public function setDeliveryPaidBy(string $deliveryPaidBy): void
    {
        $this->deliveryPaidBy = in_array($deliveryPaidBy, self::PAYERS, true)
            ? $deliveryPaidBy
            : self::PAYER_ME;
    }

    public function isDeliveryPaidByMe(): bool
    {
        return $this->deliveryPaidBy === self::PAYER_ME;
    }

    public function getSalePrice(): ?float
    {
        return $this->salePrice === null ? null : (float) $this->salePrice;
    }

    public function setSalePrice(float|string|null $salePrice): void
    {
        $this->salePrice = $salePrice === null || $salePrice === ''
            ? null
            : number_format((float) $salePrice, 2, '.', '');
    }

    public function getSupplierEarnings(): float
    {
        return (float) $this->supplierEarnings;
    }

    public function setSupplierEarnings(float|string $supplierEarnings): void
    {
        $this->supplierEarnings = number_format((float) $supplierEarnings, 2, '.', '');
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

    public function getShippingClipboardText(): string
    {
        return sprintf(
            "%s\nОтримувач:\n%s",
            $this->name,
            (string) ($this->notes ?? ''),
        );
    }

    public function isSold(): bool
    {
        return $this->isSold;
    }

    public function setIsSold(bool $isSold): void
    {
        $this->isSold = $isSold;
    }

    /** My invested costs (purchase/delivery only if I paid) + supplier earnings. */
    public function getMyCost(): float
    {
        $cost = $this->getSupplierEarnings();
        if ($this->isPurchasePaidByMe()) {
            $cost += $this->getPurchasePrice();
        }
        if ($this->isDeliveryPaidByMe()) {
            $cost += $this->getDeliveryPrice();
        }

        return $cost;
    }

    /** Deal margin: sale − purchase − delivery − supplier earnings (payer is display-only). */
    public function getMargin(): ?float
    {
        if (! $this->isSold) {
            return null;
        }

        return $this->getPreviewMargin();
    }

    /** Margin even if the item is not marked sold yet (preview / pending). */
    public function getPreviewMargin(): ?float
    {
        if ($this->salePrice === null) {
            return null;
        }

        return $this->getSalePrice()
            - $this->getPurchasePrice()
            - $this->getDeliveryPrice()
            - $this->getSupplierEarnings();
    }

    public function getTotalPurchaseValue(): float
    {
        return $this->getPurchasePrice() + $this->getDeliveryPrice();
    }

    public static function payerLabel(string $payer): string
    {
        return $payer === self::PAYER_SUPPLIER ? 'Постачальник' : 'Я';
    }

    public function getTotalSaleValue(): float
    {
        if (! $this->isSold || $this->salePrice === null) {
            return 0.0;
        }

        return $this->getSalePrice();
    }
}
