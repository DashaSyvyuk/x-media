<?php

namespace App\Controller\Admin2;

use App\Entity\AdminUser;
use App\Entity\PlanningGood;
use App\Entity\PlanningGoodBatch;
use App\Entity\Warehouse;
use App\Repository\PlanningGoodBatchRepository;
use App\Repository\PlanningGoodRepository;
use App\Service\Admin2\PlanningGoodsImportService;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Security("is_granted('ROLE_SUPER_ADMIN')")]
class GoodsController extends AbstractController
{
    public function __construct(
        private readonly PlanningGoodBatchRepository $batchRepository,
        private readonly PlanningGoodRepository $goodRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly PlanningGoodsImportService $importService,
    ) {
    }

    #[Route('/admin/goods', name: 'admin2_goods', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $view = (string) $request->query->get('view', 'grouped');
        if (! in_array($view, ['grouped', 'all'], true)) {
            $view = 'grouped';
        }

        $batches = $this->batchRepository->findAllOrdered();
        $allGoods = [];
        foreach ($batches as $batch) {
            foreach ($batch->getGoods() as $good) {
                $allGoods[] = $good;
            }
        }

        return $this->render('admin2/goods/index.html.twig', [
            'batches'     => $batches,
            'goods'       => $allGoods,
            'totals'      => self::totalsFor($allGoods),
            'view'        => $view,
            'openBatchId' => $request->query->getInt('batch'),
            'warehouses'  => $this->entityManager->getRepository(Warehouse::class)->findBy(
                ['active' => true],
                ['title' => 'ASC'],
            ),
        ]);
    }

    #[Route('/admin/goods/batches', name: 'admin2_goods_batches_create', methods: ['POST'])]
    public function createBatch(Request $request): Response
    {
        if (! $this->isCsrfTokenValid('admin2_goods', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_goods');
        }

        $dateRaw = trim((string) $request->request->get('recorded_date', ''));
        $name = trim((string) $request->request->get('name', ''));
        $date = \DateTime::createFromFormat('Y-m-d', $dateRaw) ?: null;

        if ($date === null) {
            $this->addFlash('error', 'Вкажіть дату блоку.');

            return $this->redirectToRoute('admin2_goods', ['view' => 'grouped']);
        }

        $batch = new PlanningGoodBatch();
        $batch->setRecordedDate($date);
        $batch->setName($name !== '' ? $name : null);
        $this->entityManager->persist($batch);
        $this->entityManager->flush();

        $this->addFlash('success', 'Блок створено.');

        return $this->redirectToRoute('admin2_goods', [
            'view'  => 'grouped',
            'batch' => $batch->getId(),
        ]);
    }

    #[Route(
        '/admin/goods/batches/{id}',
        name: 'admin2_goods_batches_update',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function updateBatch(Request $request, int $id): Response
    {
        if (! $this->isCsrfTokenValid('admin2_goods', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_goods');
        }

        $batch = $this->batchRepository->find($id);
        if ($batch === null) {
            $this->addFlash('error', 'Блок не знайдено.');

            return $this->redirectToRoute('admin2_goods');
        }

        $dateRaw = trim((string) $request->request->get('recorded_date', ''));
        $name = trim((string) $request->request->get('name', ''));
        $date = \DateTime::createFromFormat('Y-m-d', $dateRaw) ?: null;

        if ($date === null) {
            $this->addFlash('error', 'Вкажіть дату блоку.');

            return $this->redirectToRoute('admin2_goods', $this->redirectParams($request, $id));
        }

        $batch->setRecordedDate($date);
        $batch->setName($name !== '' ? $name : null);
        $this->entityManager->flush();

        $this->addFlash('success', 'Блок оновлено.');

        return $this->redirectToRoute('admin2_goods', $this->redirectParams($request, $id));
    }

    #[Route(
        '/admin/goods/batches/{id}/delete',
        name: 'admin2_goods_batches_delete',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function deleteBatch(Request $request, int $id): Response
    {
        if (! $this->isCsrfTokenValid('admin2_goods', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_goods');
        }

        $batch = $this->batchRepository->find($id);
        if ($batch === null) {
            $this->addFlash('error', 'Блок не знайдено.');

            return $this->redirectToRoute('admin2_goods');
        }

        $this->entityManager->remove($batch);
        $this->entityManager->flush();

        $this->addFlash('success', 'Блок і всі товари в ньому видалено.');

        return $this->redirectToRoute('admin2_goods', $this->redirectParams($request));
    }

    #[Route(
        '/admin/goods/batches/{id}/lock',
        name: 'admin2_goods_batches_lock',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function toggleBatchLock(Request $request, int $id): JsonResponse
    {
        if (! $this->isCsrfTokenValid('admin2_goods', (string) $request->request->get('_token'))) {
            return new JsonResponse(['ok' => false, 'error' => 'CSRF invalid'], 403);
        }

        $batch = $this->batchRepository->find($id);
        if ($batch === null) {
            return new JsonResponse(['ok' => false, 'error' => 'Batch not found'], 404);
        }

        $batch->setIsLocked(! $batch->isLocked());
        $this->entityManager->flush();

        return new JsonResponse([
            'ok'        => true,
            'is_locked' => $batch->isLocked(),
        ]);
    }

    #[Route('/admin/goods/import-url', name: 'admin2_goods_import_url', methods: ['POST'])]
    public function importPreviewUrl(Request $request): Response
    {
        if (! $this->isCsrfTokenValid('admin2_goods', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_goods');
        }

        $url = trim((string) $request->request->get('import_url', ''));
        if ($url === '') {
            $this->addFlash('error', 'Вставте посилання на експорт товару.');

            return $this->redirectToRoute('admin2_goods', $this->redirectParams($request));
        }

        try {
            $payload = $this->importService->fetchPayloadFromUrl($url);
            $this->storeImportPreview(
                $request,
                $payload,
                $request->request->has('create_missing_warehouses'),
                'посилання',
            );
        } catch (InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin2_goods', $this->redirectParams($request));
        } catch (\Throwable $e) {
            $this->addFlash('error', 'Помилка імпорту: ' . $e->getMessage());

            return $this->redirectToRoute('admin2_goods', $this->redirectParams($request));
        }

        return $this->redirectToRoute('admin2_goods_import_review');
    }

    #[Route('/admin/goods/import', name: 'admin2_goods_import', methods: ['POST'])]
    public function importPreviewFile(Request $request): Response
    {
        if (! $this->isCsrfTokenValid('admin2_goods', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_goods');
        }

        $file = $request->files->get('import_file');
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            $this->addFlash('error', 'Оберіть JSON-файл експорту з garaz28.');

            return $this->redirectToRoute('admin2_goods', $this->redirectParams($request));
        }

        $raw = @file_get_contents($file->getPathname());
        if ($raw === false || trim($raw) === '') {
            $this->addFlash('error', 'Не вдалося прочитати файл.');

            return $this->redirectToRoute('admin2_goods', $this->redirectParams($request));
        }

        try {
            $payload = $this->importService->parsePayloadJson($raw);
            $this->storeImportPreview(
                $request,
                $payload,
                $request->request->has('create_missing_warehouses'),
                'файл',
            );
        } catch (InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin2_goods', $this->redirectParams($request));
        } catch (\Throwable $e) {
            $this->addFlash('error', 'Помилка імпорту: ' . $e->getMessage());

            return $this->redirectToRoute('admin2_goods', $this->redirectParams($request));
        }

        return $this->redirectToRoute('admin2_goods_import_review');
    }

    #[Route('/admin/goods/import/review', name: 'admin2_goods_import_review', methods: ['GET'])]
    public function importReview(Request $request): Response
    {
        $sessionData = $request->getSession()->get(PlanningGoodsImportService::SESSION_KEY);
        if (! is_array($sessionData) || ! isset($sessionData['payload']) || ! is_array($sessionData['payload'])) {
            $this->addFlash('error', 'Немає даних для імпорту. Спочатку завантажте посилання або файл.');

            return $this->redirectToRoute('admin2_goods');
        }

        try {
            $preview = $this->importService->buildPreview($sessionData['payload']);
        } catch (InvalidArgumentException $e) {
            $request->getSession()->remove(PlanningGoodsImportService::SESSION_KEY);
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin2_goods');
        }

        return $this->render('admin2/goods/import_review.html.twig', [
            'preview'                  => $preview,
            'createMissingWarehouses'  => (bool) ($sessionData['create_missing_warehouses'] ?? true),
            'sourceLabel'              => (string) ($sessionData['source'] ?? 'дані'),
        ]);
    }

    #[Route('/admin/goods/import/confirm', name: 'admin2_goods_import_confirm', methods: ['POST'])]
    public function importConfirm(Request $request): Response
    {
        if (! $this->isCsrfTokenValid('admin2_goods', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_goods');
        }

        $session = $request->getSession();
        $sessionData = $session->get(PlanningGoodsImportService::SESSION_KEY);
        if (! is_array($sessionData) || ! isset($sessionData['payload']) || ! is_array($sessionData['payload'])) {
            $this->addFlash('error', 'Сесія імпорту закінчилась. Почніть знову.');

            return $this->redirectToRoute('admin2_goods');
        }

        /** @var list<int|string> $selectedRaw */
        $selectedRaw = $request->request->all('batch_indexes') ?: [];
        /** @var list<int|string> $updateRaw */
        $updateRaw = $request->request->all('update_indexes') ?: [];
        $selected = array_map('intval', $selectedRaw);
        $update = array_map('intval', $updateRaw);
        $createWarehouses = $request->request->has('create_missing_warehouses');

        /** @var AdminUser|null $user */
        $user = $this->getUser();
        $owner = $user instanceof AdminUser ? $user : null;

        try {
            $result = $this->importService->importSelected(
                $sessionData['payload'],
                $selected,
                $update,
                $owner,
                $createWarehouses,
            );
        } catch (InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin2_goods_import_review');
        } catch (\Throwable $e) {
            $this->addFlash('error', 'Помилка імпорту: ' . $e->getMessage());

            return $this->redirectToRoute('admin2_goods_import_review');
        }

        $session->remove(PlanningGoodsImportService::SESSION_KEY);

        $parts = [];
        if ($result['batches_created'] > 0) {
            $parts[] = sprintf('створено %d', $result['batches_created']);
        }
        if ($result['batches_updated'] > 0) {
            $parts[] = sprintf('оновлено %d', $result['batches_updated']);
        }
        if ($result['batches_skipped'] > 0) {
            $parts[] = sprintf('пропущено %d', $result['batches_skipped']);
        }
        $message = $parts === []
            ? 'Нічого не імпортовано.'
            : 'Блоки: ' . implode(', ', $parts) . sprintf('. Товарів: %d.', $result['goods']);
        if ($result['warehouses_created'] > 0) {
            $message .= sprintf(' Створено складів: %d.', $result['warehouses_created']);
        }
        $this->addFlash('success', $message);

        return $this->redirectToRoute('admin2_goods', ['view' => 'grouped']);
    }

    #[Route('/admin/goods/import/cancel', name: 'admin2_goods_import_cancel', methods: ['POST'])]
    public function importCancel(Request $request): Response
    {
        if ($this->isCsrfTokenValid('admin2_goods', (string) $request->request->get('_token'))) {
            $request->getSession()->remove(PlanningGoodsImportService::SESSION_KEY);
        }

        return $this->redirectToRoute('admin2_goods');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function storeImportPreview(
        Request $request,
        array $payload,
        bool $createMissingWarehouses,
        string $source,
    ): void {
        $request->getSession()->set(PlanningGoodsImportService::SESSION_KEY, [
            'payload'                   => $payload,
            'create_missing_warehouses' => $createMissingWarehouses,
            'source'                    => $source,
        ]);
    }

    #[Route('/admin/goods', name: 'admin2_goods_create', methods: ['POST'])]
    public function createGood(Request $request): Response
    {
        if (! $this->isCsrfTokenValid('admin2_goods', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_goods');
        }

        $data = $this->parseGoodRequest($request, true);
        if ($data === null) {
            return $this->redirectToRoute('admin2_goods', $this->redirectParams($request));
        }

        $createCount = $data['create_count'];
        unset($data['create_count']);

        for ($i = 0; $i < $createCount; ++$i) {
            $good = new PlanningGood();
            $this->applyGoodData($good, $data);
            $this->entityManager->persist($good);
        }

        $this->entityManager->flush();

        $this->addFlash('success', $createCount === 1 ? 'Товар додано.' : sprintf('Додано %d товари.', $createCount));

        return $this->redirectToRoute('admin2_goods', $this->redirectParams($request, $data['batch']->getId()));
    }

    #[Route('/admin/goods/{id}', name: 'admin2_goods_update', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function updateGood(Request $request, int $id): Response
    {
        if (! $this->isCsrfTokenValid('admin2_goods', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_goods');
        }

        $good = $this->goodRepository->find($id);
        if ($good === null) {
            $this->addFlash('error', 'Товар не знайдено.');

            return $this->redirectToRoute('admin2_goods');
        }

        $data = $this->parseGoodRequest($request, false);
        if ($data === null) {
            return $this->redirectToRoute('admin2_goods', $this->redirectParams($request));
        }

        $this->applyGoodData($good, $data);

        try {
            $this->entityManager->flush();
        } catch (\Throwable $e) {
            $this->addFlash(
                'error',
                'Не вдалося зберегти товар. Перевірте, що виконано міграції БД (поля «хто вклав»). '
                . $e->getMessage(),
            );

            return $this->redirectToRoute('admin2_goods', $this->redirectParams($request, $data['batch']->getId()));
        }

        $this->addFlash('success', 'Товар оновлено.');

        return $this->redirectToRoute('admin2_goods', $this->redirectParams($request, $data['batch']->getId()));
    }

    #[Route('/admin/goods/{id}/delete', name: 'admin2_goods_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function deleteGood(Request $request, int $id): Response
    {
        if (! $this->isCsrfTokenValid('admin2_goods', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_goods');
        }

        $good = $this->goodRepository->find($id);
        if ($good === null) {
            $this->addFlash('error', 'Товар не знайдено.');

            return $this->redirectToRoute('admin2_goods');
        }

        $batchId = $good->getBatch()?->getId();
        $this->entityManager->remove($good);
        $this->entityManager->flush();

        $this->addFlash('success', 'Товар видалено.');

        return $this->redirectToRoute('admin2_goods', $this->redirectParams($request, $batchId));
    }

    /**
     * @param list<PlanningGood> $goods
     *
     * @return array{
     *     count: int,
     *     sold_count: int,
     *     purchase: float,
     *     delivery: float,
     *     supplier_earnings: float,
     *     sale: float,
     *     margin: float
     * }
     */
    public static function totalsFor(array $goods): array
    {
        $purchase = 0.0;
        $delivery = 0.0;
        $supplierEarnings = 0.0;
        $sale = 0.0;
        $margin = 0.0;
        $soldCount = 0;

        foreach ($goods as $good) {
            $purchase += $good->getTotalPurchaseValue();
            $delivery += $good->getDeliveryPrice();
            $supplierEarnings += $good->getSupplierEarnings();
            $sale += $good->getTotalSaleValue();
            $itemMargin = $good->getMargin();
            if ($itemMargin !== null) {
                $margin += $itemMargin;
            }
            if ($good->isSold()) {
                ++$soldCount;
            }
        }

        return [
            'count'             => count($goods),
            'sold_count'        => $soldCount,
            'purchase'          => $purchase,
            'delivery'          => $delivery,
            'supplier_earnings' => $supplierEarnings,
            'sale'              => $sale,
            'margin'            => $margin,
        ];
    }

    /**
     * @return array{
     *     batch: PlanningGoodBatch,
     *     warehouse: ?Warehouse,
     *     name: string,
     *     purchase_price: float,
     *     purchase_paid_by: string,
     *     delivery_price: float,
     *     delivery_paid_by: string,
     *     supplier_earnings: float,
     *     notes: ?string,
     *     sale_price: ?float,
     *     is_sold: bool,
     *     create_count?: int
     * }|null
     */
    private function parseGoodRequest(Request $request, bool $isCreate): ?array
    {
        $batchId = $request->request->getInt('planning_good_batch_id');
        $batch = $this->batchRepository->find($batchId);
        if ($batch === null) {
            $this->addFlash('error', 'Оберіть блок.');

            return null;
        }

        $name = trim((string) $request->request->get('name', ''));
        if ($name === '') {
            $this->addFlash('error', 'Вкажіть назву.');

            return null;
        }

        $purchaseRaw = $request->request->get('purchase_price');
        if ($purchaseRaw === null || $purchaseRaw === '' || ! is_numeric($purchaseRaw) || (float) $purchaseRaw < 0) {
            $this->addFlash('error', 'Вкажіть ціну закупки.');

            return null;
        }

        $deliveryRaw = $request->request->get('delivery_price', 0);
        $delivery = is_numeric($deliveryRaw) ? max(0.0, (float) $deliveryRaw) : 0.0;
        $supplierRaw = $request->request->get('supplier_earnings', 0);
        $supplierEarnings = is_numeric($supplierRaw) ? max(0.0, (float) $supplierRaw) : 0.0;
        $notes = trim((string) $request->request->get('notes', ''));
        $purchasePaidBy = $this->resolvePayer($request->request->get('purchase_paid_by'));
        $deliveryPaidBy = $this->resolvePayer($request->request->get('delivery_paid_by'));
        $isSold = $request->request->getBoolean('is_sold');
        $saleRaw = $request->request->get('sale_price');
        $salePrice = null;

        if ($isSold) {
            if ($saleRaw === null || $saleRaw === '' || ! is_numeric($saleRaw) || (float) $saleRaw < 0) {
                $this->addFlash('error', 'Вкажіть ціну продажу для проданого товару.');

                return null;
            }
            $salePrice = (float) $saleRaw;
        }

        $warehouseId = $request->request->getInt('warehouse_id');
        $warehouse = null;
        if ($warehouseId > 0) {
            $warehouse = $this->entityManager->getRepository(Warehouse::class)->find($warehouseId);
        }

        $data = [
            'batch'              => $batch,
            'warehouse'          => $warehouse,
            'name'               => $name,
            'purchase_price'     => (float) $purchaseRaw,
            'purchase_paid_by'   => $purchasePaidBy,
            'delivery_price'     => $delivery,
            'delivery_paid_by'   => $deliveryPaidBy,
            'supplier_earnings'  => $supplierEarnings,
            'notes'              => $notes !== '' ? $notes : null,
            'sale_price'         => $salePrice,
            'is_sold'            => $isSold,
        ];

        if ($isCreate) {
            $createCount = $request->request->getInt('create_count', 1);
            if ($createCount < 1 || $createCount > 999) {
                $this->addFlash('error', 'Вкажіть кількість від 1 до 999.');

                return null;
            }
            $data['create_count'] = $createCount;
        }

        return $data;
    }

    /**
     * @param array{
     *     batch: PlanningGoodBatch,
     *     warehouse: ?Warehouse,
     *     name: string,
     *     purchase_price: float,
     *     purchase_paid_by: string,
     *     delivery_price: float,
     *     delivery_paid_by: string,
     *     supplier_earnings: float,
     *     notes: ?string,
     *     sale_price: ?float,
     *     is_sold: bool
     * } $data
     */
    private function applyGoodData(PlanningGood $good, array $data): void
    {
        $good->setBatch($data['batch']);
        $good->setWarehouse($data['warehouse']);
        $good->setName($data['name']);
        $good->setPurchasePrice($data['purchase_price']);
        $good->setPurchasePaidBy($data['purchase_paid_by']);
        $good->setDeliveryPrice($data['delivery_price']);
        $good->setDeliveryPaidBy($data['delivery_paid_by']);
        $good->setSupplierEarnings($data['supplier_earnings']);
        $good->setNotes($data['notes']);
        $good->setIsSold($data['is_sold']);
        $good->setSalePrice($data['is_sold'] ? $data['sale_price'] : null);
    }

    /**
     * @return array{view: string, batch?: int}
     */
    private function redirectParams(Request $request, ?int $batchId = null): array
    {
        $view = (string) $request->request->get('view', $request->query->get('view', 'grouped'));
        if (! in_array($view, ['grouped', 'all'], true)) {
            $view = 'grouped';
        }

        $params = ['view' => $view];
        if ($batchId !== null && $view === 'grouped') {
            $params['batch'] = $batchId;
        }

        return $params;
    }

    private function resolvePayer(mixed $raw): string
    {
        if (is_array($raw)) {
            $raw = end($raw);
        }

        $payer = is_string($raw) || is_numeric($raw) ? (string) $raw : PlanningGood::PAYER_ME;

        return in_array($payer, PlanningGood::PAYERS, true) ? $payer : PlanningGood::PAYER_ME;
    }
}
