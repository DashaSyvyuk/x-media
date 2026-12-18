<?php

namespace App\Service\Admin2;

use App\Entity\AdminUser;
use App\Entity\PlanningGood;
use App\Entity\PlanningGoodBatch;
use App\Entity\Warehouse;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class PlanningGoodsImportService
{
    public const FORMAT = 'garaz28.planning_goods';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    /**
     * Fetch a garaz28 share URL (`/goods/share/{token}`) and import its JSON payload.
     *
     * @return array{batches: int, goods: int, warehouses_created: int}
     */
    public function importFromUrl(
        string $url,
        ?AdminUser $warehouseOwner = null,
        bool $createMissingWarehouses = true,
    ): array {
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

        return $this->importPayload($payload, $warehouseOwner, $createMissingWarehouses);
    }

    /**
     * @return array{batches: int, goods: int, warehouses_created: int}
     */
    public function importJson(
        string $raw,
        ?AdminUser $warehouseOwner = null,
        bool $createMissingWarehouses = true,
    ): array {
        $payload = json_decode($raw, true);
        if (! is_array($payload)) {
            throw new InvalidArgumentException('Некоректний JSON-файл.');
        }

        return $this->importPayload($payload, $warehouseOwner, $createMissingWarehouses);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{batches: int, goods: int, warehouses_created: int}
     */
    public function importPayload(
        array $payload,
        ?AdminUser $warehouseOwner = null,
        bool $createMissingWarehouses = true,
    ): array {
        $format = $payload['format'] ?? null;
        $version = (int) ($payload['version'] ?? 0);

        if ($format !== self::FORMAT || $version < 1) {
            throw new InvalidArgumentException('Дані не схожі на експорт товару з garaz28.');
        }

        $batches = $payload['batches'] ?? null;
        if (! is_array($batches) || $batches === []) {
            throw new InvalidArgumentException('Немає блоків для імпорту.');
        }

        /** @var array<string, Warehouse> $warehousesByTitle */
        $warehousesByTitle = [];
        foreach ($this->entityManager->getRepository(Warehouse::class)->findAll() as $warehouse) {
            $warehousesByTitle[mb_strtolower(trim($warehouse->getTitle()))] = $warehouse;
        }

        $warehousesCreated = 0;
        $batchesCreated = 0;
        $goodsCreated = 0;

        $this->entityManager->beginTransaction();

        try {
            foreach ($batches as $index => $batchData) {
                if (! is_array($batchData)) {
                    continue;
                }

                $recordedDate = $batchData['recorded_date'] ?? null;
                if (! is_string($recordedDate) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $recordedDate)) {
                    throw new InvalidArgumentException(sprintf('Блок #%d: некоректна дата.', $index + 1));
                }

                $date = DateTime::createFromFormat('Y-m-d', $recordedDate);
                if ($date === false) {
                    throw new InvalidArgumentException(sprintf('Блок #%d: некоректна дата.', $index + 1));
                }

                $name = trim((string) ($batchData['name'] ?? ''));
                $batch = new PlanningGoodBatch();
                $batch->setRecordedDate($date);
                $batch->setName($name !== '' ? $name : null);
                $this->entityManager->persist($batch);
                ++$batchesCreated;

                $goods = $batchData['goods'] ?? [];
                if (! is_array($goods)) {
                    continue;
                }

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

                    $good = new PlanningGood();
                    $good->setBatch($batch);
                    $good->setWarehouse($warehouse);
                    $good->setName($goodName);
                    $good->setPurchasePrice((float) ($goodData['purchase_price'] ?? 0));
                    $good->setDeliveryPrice((float) ($goodData['delivery_price'] ?? 0));
                    $good->setSupplierEarnings(is_numeric($supplierEarnings) ? (float) $supplierEarnings : 0.0);
                    $good->setNotes($notes !== '' ? $notes : null);
                    $good->setIsSold($isSold);
                    $good->setSalePrice($isSold && $salePrice !== null && $salePrice !== ''
                        ? (float) $salePrice
                        : null);

                    $this->entityManager->persist($good);
                    ++$goodsCreated;
                }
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
            'batches'             => $batchesCreated,
            'goods'               => $goodsCreated,
            'warehouses_created'  => $warehousesCreated,
        ];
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
