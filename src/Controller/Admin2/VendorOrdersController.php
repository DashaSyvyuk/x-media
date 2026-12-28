<?php

namespace App\Controller\Admin2;

use App\Entity\VendorOrder;
use App\Entity\VendorOrderItem;
use App\Form\Admin2\VendorOrderType;
use App\Repository\OrderFulfillmentLinkRepository;
use App\Repository\SupplierRepository;
use App\Repository\VendorOrderRepository;
use App\Service\Admin2\Admin2Paginator;
use App\Service\Admin2\OrderClipboardFormatter;
use Doctrine\ORM\EntityManagerInterface;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Security("is_granted('ROLE_SUPER_ADMIN')")]
class VendorOrdersController extends AbstractController
{
    public function __construct(
        private readonly VendorOrderRepository $vendorOrderRepository,
        private readonly SupplierRepository $supplierRepository,
        private readonly OrderFulfillmentLinkRepository $fulfillmentLinkRepository,
        private readonly Admin2Paginator $admin2Paginator,
        private readonly OrderClipboardFormatter $clipboardFormatter,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/admin/vendor-orders', name: 'admin2_vendor_orders', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $search     = trim((string) $request->query->get('q', ''));
        $status     = (string) $request->query->get('status', '');
        $supplierId = $request->query->getInt('supplier', 0) ?: null;
        $sort       = (string) $request->query->get('sort', 'id');
        $direction  = (string) $request->query->get('dir', 'DESC');
        $page       = $request->query->getInt('page', 1);
        $perPage = $this->admin2Paginator->normalizePerPage(
            $request->query->getInt('perPage', Admin2Paginator::DEFAULT_PER_PAGE),
        );

        $query = $this->vendorOrderRepository->createAdminListQueryBuilder(
            $search,
            $status,
            $supplierId,
            $sort,
            $direction,
        );

        $pagination = $this->admin2Paginator->paginate($query, $page, $perPage);
        $copyTexts = [];
        foreach ($pagination as $item) {
            if ($item instanceof VendorOrder) {
                $copyTexts[$item->getId()] = $this->clipboardFormatter->formatVendorOrder($item);
            }
        }

        return $this->render('admin2/vendor_orders/index.html.twig', [
            'pagination'     => $pagination,
            'copyTexts'      => $copyTexts,
            'suppliers'      => $this->supplierRepository->findBy(['active' => true], ['title' => 'ASC']),
            'statusChoices'  => VendorOrder::STATUSES,
            'search'         => $search,
            'status'         => $status,
            'supplierId'     => $supplierId ?? 0,
            'sort'           => $sort,
            'direction'      => strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC',
            'perPage'        => $perPage,
            'perPageOptions' => Admin2Paginator::PER_PAGE_OPTIONS,
        ]);
    }

    #[Route('/admin/vendor-orders/new', name: 'admin2_vendor_orders_new', methods: ['GET', 'POST'])]
    public function createNew(Request $request): Response
    {
        $order = new VendorOrder();
        $order->setStatus(VendorOrder::STATUS_NEW);
        $order->addItem(new VendorOrderItem());

        return $this->handleForm($request, $order, true);
    }

    #[Route('/admin/vendor-orders/{id}/edit', name: 'admin2_vendor_orders_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, int $id): Response
    {
        $order = $this->vendorOrderRepository->find($id);
        if (! $order instanceof VendorOrder) {
            throw $this->createNotFoundException('Замовлення постачальника не знайдено.');
        }

        if ($order->getItems()->isEmpty() && trim($order->getProductTitle()) !== '') {
            $legacyItem = new VendorOrderItem();
            $legacyItem->setTitle($order->getProductTitle());
            $legacyItem->setPrice($order->getPrice());
            $order->addItem($legacyItem);
        }

        return $this->handleForm($request, $order, false);
    }

    #[Route('/admin/vendor-orders/{id}/clone', name: 'admin2_vendor_orders_clone', methods: ['POST'])]
    public function clone(Request $request, int $id): Response
    {
        if (! $this->isCsrfTokenValid('vendor_order_action', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_vendor_orders', $request->query->all());
        }

        $source = $this->vendorOrderRepository->find($id);
        if (! $source instanceof VendorOrder) {
            $this->addFlash('error', 'Замовлення постачальника не знайдено.');

            return $this->redirectToRoute('admin2_vendor_orders', $request->query->all());
        }

        $orderNumber = trim((string) $request->request->get('supplier_order_number', ''));
        if ($orderNumber === '') {
            $this->addFlash('error', 'Вкажіть номер замовлення постачальника.');

            return $this->redirectToRoute('admin2_vendor_orders', $request->query->all());
        }

        $clone = new VendorOrder();
        $clone->setSupplier($source->getSupplier());
        $clone->setSupplierOrderNumber($orderNumber);
        $clone->setNotes($source->getNotes());
        $clone->setStatus($source->getStatus());

        if ($source->getItems()->isEmpty() && trim($source->getProductTitle()) !== '') {
            $legacyItem = new VendorOrderItem();
            $legacyItem->setTitle($source->getProductTitle());
            $legacyItem->setPrice($source->getPrice());
            $clone->addItem($legacyItem);
        } else {
            foreach ($source->getItems() as $item) {
                $copy = new VendorOrderItem();
                $copy->setTitle($item->getTitle());
                $copy->setQuantity($item->getQuantity());
                $copy->setPrice($item->getPrice());
                $clone->addItem($copy);
            }
        }

        $clone->syncFromItems();
        $this->entityManager->persist($clone);
        $this->entityManager->flush();

        $this->addFlash(
            'success',
            sprintf('Замовлення постачальника скопійовано як #%d.', $clone->getId()),
        );

        return $this->redirectToRoute('admin2_vendor_orders_edit', ['id' => $clone->getId()]);
    }

    #[Route('/admin/vendor-orders/{id}/complete', name: 'admin2_vendor_orders_complete', methods: ['POST'])]
    public function complete(Request $request, int $id): Response
    {
        if (! $this->isCsrfTokenValid('vendor_order_action', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectBack($request);
        }

        $order = $this->vendorOrderRepository->find($id);
        if ($order instanceof VendorOrder) {
            $order->setStatus(VendorOrder::STATUS_COMPLETED);
            $this->entityManager->flush();
            $this->addFlash('success', 'Замовлення постачальника позначено як реалізоване.');
        }

        return $this->redirectBack($request);
    }

    #[Route('/admin/vendor-orders/{id}/delete', name: 'admin2_vendor_orders_delete', methods: ['POST'])]
    public function delete(Request $request, int $id): Response
    {
        if (! $this->isCsrfTokenValid('vendor_order_action', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectBack($request);
        }

        $order = $this->vendorOrderRepository->find($id);
        if ($order === null) {
            $this->addFlash('error', 'Замовлення постачальника не знайдено.');

            return $this->redirectBack($request);
        }

        $label = $order->getSupplierOrderNumber() !== ''
            ? $order->getSupplierOrderNumber()
            : ('#' . $order->getId());

        $this->entityManager->remove($order);
        $this->entityManager->flush();

        $this->addFlash('success', sprintf('Замовлення постачальника «%s» видалено.', $label));

        return $this->redirectBack($request);
    }

    private function handleForm(Request $request, VendorOrder $order, bool $isNew): Response
    {
        $form = $this->createForm(VendorOrderType::class, $order);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            foreach ($order->getItems()->toArray() as $item) {
                if (trim($item->getTitle()) === '') {
                    $order->removeItem($item);
                }
            }

            $order->syncFromItems();

            if (trim($order->getProductTitle()) === '') {
                $this->addFlash('error', 'Додайте хоча б один товар.');

                return $this->render('admin2/vendor_orders/edit.html.twig', [
                    'vendorOrder'     => $order,
                    'form'            => $form,
                    'isNew'           => $isNew,
                    'copyText'        => $isNew ? null : $this->clipboardFormatter->formatVendorOrder($order),
                    'linkedCustomers' => $this->presentLinkedCustomers($order, $isNew),
                ]);
            }

            if ($isNew) {
                $this->entityManager->persist($order);
            }
            $this->entityManager->flush();

            $this->addFlash('success', 'Замовлення постачальника збережено.');

            return $this->redirectToRoute('admin2_vendor_orders');
        }

        return $this->render('admin2/vendor_orders/edit.html.twig', [
            'vendorOrder'     => $order,
            'form'            => $form,
            'isNew'           => $isNew,
            'copyText'        => $isNew ? null : $this->clipboardFormatter->formatVendorOrder($order),
            'linkedCustomers' => $this->presentLinkedCustomers($order, $isNew),
        ]);
    }

    /**
     * @return list<array{type: string, id: int, label: string, url: string|null}>
     */
    private function presentLinkedCustomers(VendorOrder $order, bool $isNew): array
    {
        if ($isNew || $order->getId() <= 0) {
            return [];
        }

        $result = [];
        foreach ($this->fulfillmentLinkRepository->findByVendorOrderId($order->getId()) as $link) {
            if ($link->getOrder() !== null) {
                $customerOrder = $link->getOrder();
                $result[] = [
                    'type'  => 'local',
                    'id'    => $customerOrder->getId(),
                    'label' => $customerOrder->getOrderNumber(),
                    'url'   => $this->generateUrl('admin2_orders_edit', ['id' => $customerOrder->getId()]),
                ];
            } elseif ($link->getRozetkaOrderId() !== null) {
                $rozetkaId = $link->getRozetkaOrderId();
                $result[] = [
                    'type'  => 'rozetka',
                    'id'    => $rozetkaId,
                    'label' => 'RZ ' . $rozetkaId,
                    'url'   => $this->generateUrl('admin2_rozetka_orders_show', ['id' => $rozetkaId]),
                ];
            }
        }

        return $result;
    }

    private function redirectBack(Request $request): Response
    {
        $redirect = (string) $request->request->get('_redirect', '');
        if ($redirect !== '' && str_starts_with($redirect, '/admin/')) {
            return $this->redirect($redirect);
        }

        return $this->redirectToRoute('admin2_vendor_orders');
    }
}
