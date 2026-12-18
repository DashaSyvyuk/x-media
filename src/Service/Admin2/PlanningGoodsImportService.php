<?php

namespace App\Service\Admin2;

use App\Entity\AdminUser;
use App\Entity\PlanningGood;
use App\Entity\PlanningGoodBatch;
use App\Entity\Warehouse;
use App\Repository\PlanningGoodBatchRepository;
use DateTime;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class PlanningGoodsImportService
{
    public const FORMAT = 'garaz28.planning_goods';

    public const SESSION_KEY = 'admin2_goods_import';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly HttpClientInterface $httpClient,
        private readonly PlanningGoodBatchRepository $batchRepository,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchPayloadFromUrl(string $url): array
    {
        $url = trim($url);
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('Некоректне посилання.');
        }

        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => 20,
                'headers' => [
                    'Accept'     => 'application/json',
                    'User-Agent' => 'XMediaGoodsTransfer/1.0',
                ],
            ]);
            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (TransportExceptionInterface $e) {
            throw new InvalidArgumentException(
                'Не вдалося відкрити посилання. Перевір, що сайт доступний.',
                0,
                $e,
            );
        }

        if ($status < 200 || $status >= 300) {
            throw new InvalidArgumentException(sprintf(
                'Посилання недоступне (код %d).',
                $status,
            ));
        }

        $payload = json_decode($body, true);
        if (! is_array($payload)) {
            throw new InvalidArgumentException('За посиланням немає коректних даних товару.');
        }

        return $this->assertValidPayload($payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function parsePayloadJson(string $raw): array
    {
        $payload = json_decode($raw, true);
        if (! is_array($payload)) {
            throw new InvalidArgumentException('Некоректний JSON-файл.');
        }

        return $this->assertValidPayload($payload);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return list<array{
     *     index: int,
     *     recorded_date: string,
     *     name: ?string,
     *     label: string,
     *     goods_count: int,
     *     exists: bool,
     *     existing_batch_id: ?int,
     *     existing_goods_count: int
     * }>
     */
    public function buildPreview(array $payload): array
    {
        $payload = $this->assertValidPayload($payload);
        $preview = [];

        foreach ($payload['batches'] as $index => $batchData) {
            if (! is_array($batchData)) {
                continue;
            }

            $recordedDate = $this->requireDate($batchData, $index);
            $name = $this->normalizeBatchName($batchData['name'] ?? null);
            $goods = is_array($batchData['goods'] ?? null) ? $batchData['goods'] : [];
            $existing = $this->findExistingBatch($recordedDate, $name);

            $preview[] = [
                'index'               => (int) $index,
                'recorded_date'       => $recordedDate,
                'name'                => $name,
                'label'               => $this->batchLabel($recordedDate, $name),
                'goods_count'         => count($goods),
                'exists'              => $existing instanceof PlanningGoodBatch,
                'existing_batch_id'   => $existing?->getId(),
                'existing_goods_count' => $existing instanceof PlanningGoodBatch
                    ? $existing->getGoods()->count()
                    : 0,
            ];
        }

        if ($preview === []) {
            throw new InvalidArgumentException('Немає блоків для імпорту.');
        }

        return $preview;
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<int>            $selectedIndexes
     * @param list<int>            $updateIndexes   existing batches the user chose to overwrite
     *
     * @return array{
     *     batches_created: int,
     *     batches_updated: int,
     *     batches_skipped: int,
     *     goods: int,
     *     warehouses_created: int
     * }
     */
    public function importSelected(
        array $payload,
        array $selectedIndexes,
        array $updateIndexes,
        ?AdminUser $warehouseOwner = null,
        bool $createMissingWarehouses = true,
    ): array {
        $payload = $this->assertValidPayload($payload);
        $batches = $payload['batches'];

        $selected = array_values(array_unique(array_map('intval', $selectedIndexes)));
        $update = array_fill_keys(array_map('intval', $updateIndexes), true);

        if ($selected === []) {
            throw new InvalidArgumentException('Оберіть хоча б один блок.');
        }

        /** @var array<string, Warehouse> $warehousesByTitle */
        $warehousesByTitle = [];
        foreach ($this->entityManager->getRepository(Warehouse::class)->findAll() as $warehouse) {
            $warehousesByTitle[mb_strtolower(trim($warehouse->getTitle()))] = $warehouse;
        }

        $warehousesCreated = 0;
        $batchesCreated = 0;
        $batchesUpdated = 0;
        $batchesSkipped = 0;
        $goodsCreated = 0;

        $this->entityManager->beginTransaction();

        try {
            foreach ($selected as $index) {
                if (! isset($batches[$index]) || ! is_array($batches[$index])) {
                    throw new InvalidArgumentException(sprintf('Блок #%d не знайдено в даних.', $index + 1));
                }

                $batchData = $batches[$index];
                $recordedDate = $this->requireDate($batchData, $index);
                $name = $this->normalizeBatchName($batchData['name'] ?? null);
                $existing = $this->findExistingBatch($recordedDate, $name);

                if ($existing instanceof PlanningGoodBatch) {
                    if (! isset($update[$index])) {
                        ++$batchesSkipped;
                        continue;
                    }

                    $this->replaceBatchGoods(
                        $existing,
                        $batchData,
                        $index,
                        $warehousesByTitle,
                        $createMissingWarehouses,
                        $warehouseOwner,
                        $warehousesCreated,
                        $goodsCreated,
                    );
                    $existing->setName($name);
                    $existing->setIsLocked((bool) ($batchData['is_locked'] ?? false));
                    $date = DateTime::createFromFormat('Y-m-d', $recordedDate);
                    if ($date instanceof DateTimeInterface) {
                        $existing->setRecordedDate($date);
                    }
                    ++$batchesUpdated;
                    continue;
                }

                $date = DateTime::createFromFormat('Y-m-d', $recordedDate);
                if ($date === false) {
                    throw new InvalidArgumentException(sprintf('Блок #%d: некоректна дата.', $index + 1));
                }

                $batch = new PlanningGoodBatch();
                $batch->setRecordedDate($date);
                $batch->setName($name);
                $batch->setIsLocked((bool) ($batchData['is_locked'] ?? false));
                $this->entityManager->persist($batch);
                ++$batchesCreated;

                $goodsCreated += $this->addGoodsToBatch(
                    $batch,
                    $batchData,
                    $index,
                    $warehousesByTitle,
                    $createMissingWarehouses,
                    $warehouseOwner,
                    $warehousesCreated,
                );
            }

            $this->entityManager->flush();
            $this->entityManager->commit();
        } catch (\Throwable $e) {
            $this->entityManager->rollback();

            if ($e instanceof InvalidArgumentException) {
                throw $e;
            }

            throw new RuntimeException('Не вдалося імпортувати дані: ' . $e->getMessage(), 0, $e);
        }

        return [
            'batches_created'    => $batchesCreated,
            'batches_updated'    => $batchesUpdated,
            'batches_skipped'    => $batchesSkipped,
            'goods'              => $goodsCreated,
            'warehouses_created' => $warehousesCreated,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function assertValidPayload(array $payload): array
    {
        $format = $payload['format'] ?? null;
        $version = (int) ($payload['version'] ?? 0);

        if ($format !== self::FORMAT || $version < 1) {
            throw new InvalidArgumentException('Дані не схожі на експорт товару з garaz28.');
        }

        $batches = $payload['batches'] ?? null;
        if (! is_array($batches) || $batches === []) {
            throw new InvalidArgumentException('Немає блоків для імпорту.');
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $batchData
     */
    private function requireDate(array $batchData, int $index): string
    {
        $recordedDate = $batchData['recorded_date'] ?? null;
        if (! is_string($recordedDate) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $recordedDate)) {
            throw new InvalidArgumentException(sprintf('Блок #%d: некоректна дата.', $index + 1));
        }

        return $recordedDate;
    }

    private function normalizeBatchName(mixed $name): ?string
    {
        $name = trim((string) ($name ?? ''));

        return $name !== '' ? $name : null;
    }

    private function batchLabel(string $recordedDate, ?string $name): string
    {
        $date = DateTime::createFromFormat('Y-m-d', $recordedDate);
        $dateLabel = $date instanceof DateTimeInterface ? $date->format('d.m.Y') : $recordedDate;

        return sprintf('%s — %s', $dateLabel, $name ?: 'Без назви');
    }

    private function findExistingBatch(string $recordedDate, ?string $name): ?PlanningGoodBatch
    {
        return $this->batchRepository->findOneByDateAndName($recordedDate, $name);
    }

    /**
     * @param array<string, mixed>     $batchData
     * @param array<string, Warehouse> $warehousesByTitle
     */
    private function replaceBatchGoods(
        PlanningGoodBatch $batch,
        array $batchData,
        int $index,
        array &$warehousesByTitle,
        bool $createMissingWarehouses,
        ?AdminUser $warehouseOwner,
        int &$warehousesCreated,
        int &$goodsCreated,
    ): void {
        foreach ($batch->getGoods()->toArray() as $good) {
            $batch->removeGood($good);
            $this->entityManager->remove($good);
        }

        $goodsCreated += $this->addGoodsToBatch(
            $batch,
            $batchData,
            $index,
            $warehousesByTitle,
            $createMissingWarehouses,
            $warehouseOwner,
            $warehousesCreated,
        );
    }

    /**
     * @param array<string, mixed>     $batchData
     * @param array<string, Warehouse> $warehousesByTitle
     */
    private function addGoodsToBatch(
        PlanningGoodBatch $batch,
        array $batchData,
        int $index,
        array &$warehousesByTitle,
        bool $createMissingWarehouses,
        ?AdminUser $warehouseOwner,
        int &$warehousesCreated,
    ): int {
        $goods = $batchData['goods'] ?? [];
        if (! is_array($goods)) {
            return 0;
        }

        $created = 0;
        foreach ($goods as $goodIndex => $goodData) {
            if (! is_array($goodData)) {
                continue;
            }

            $goodName = trim((string) ($goodData['name'] ?? ''));
            if ($goodName === '') {
                throw new InvalidArgumentException(sprintf(
                    'Блок #%d, товар #%d: порожня назва.',
                    $index + 1,
                    $goodIndex + 1,
                ));
            }

            $warehouse = $this->resolveWarehouse(
                trim((string) ($goodData['warehouse'] ?? '')),
                $warehousesByTitle,
                $createMissingWarehouses,
                $warehouseOwner,
                $warehousesCreated,
            );

            $isSold = (bool) ($goodData['is_sold'] ?? false);
            $salePrice = $goodData['sale_price'] ?? null;
            $notes = trim((string) ($goodData['notes'] ?? $goodData['note'] ?? ''));
            $supplierEarnings = $goodData['supplier_earnings'] ?? $goodData['supplierEarnings'] ?? 0;

            $purchasePaidBy = (string) ($goodData['purchase_paid_by'] ?? PlanningGood::PAYER_ME);
            $deliveryPaidBy = (string) ($goodData['delivery_paid_by'] ?? PlanningGood::PAYER_ME);

            $good = new PlanningGood();
            $good->setBatch($batch);
            $good->setWarehouse($warehouse);
            $good->setName($goodName);
            $good->setPurchasePrice((float) ($goodData['purchase_price'] ?? 0));
            $good->setPurchasePaidBy($purchasePaidBy);
            $good->setDeliveryPrice((float) ($goodData['delivery_price'] ?? 0));
            $good->setDeliveryPaidBy($deliveryPaidBy);
            $good->setSupplierEarnings(is_numeric($supplierEarnings) ? (float) $supplierEarnings : 0.0);
            $good->setNotes($notes !== '' ? $notes : null);
            $good->setIsSold($isSold);
            $good->setSalePrice($isSold && $salePrice !== null && $salePrice !== ''
                ? (float) $salePrice
                : null);

            $this->entityManager->persist($good);
            ++$created;
        }

        return $created;
    }

    /**
     * @param array<string, Warehouse> $warehousesByTitle
     */
    private function resolveWarehouse(
        string $warehouseTitle,
        array &$warehousesByTitle,
        bool $createMissingWarehouses,
        ?AdminUser $warehouseOwner,
        int &$warehousesCreated,
    ): ?Warehouse {
        if ($warehouseTitle === '') {
            return null;
        }

        $key = mb_strtolower($warehouseTitle);
        if (isset($warehousesByTitle[$key])) {
            return $warehousesByTitle[$key];
        }

        if (! $createMissingWarehouses || $warehouseOwner === null) {
            return null;
        }

        $warehouse = new Warehouse();
        $warehouse->setTitle($warehouseTitle);
        $warehouse->setAddress('');
        $warehouse->setCity('');
        $warehouse->setNotes(null);
        $warehouse->setActive(true);
        $warehouse->setAdminUser($warehouseOwner);
        $this->entityManager->persist($warehouse);

        $warehousesByTitle[$key] = $warehouse;
        ++$warehousesCreated;

        return $warehouse;
    }
}
