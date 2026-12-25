<?php

namespace App\Controller\Admin2;

use App\Entity\Order;
use App\Repository\OrderRepository;
use App\Service\Admin2\RozetkaOrderPaymentResolver;
use App\Service\Admin2\RozetkaSellerApiClient;
use DateTimeImmutable;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Security("is_granted('ROLE_SUPER_ADMIN') or is_granted('ROLE_ADMIN')")]
class ScreenshotOrdersController extends AbstractController
{
    private const SESSION_HIDDEN = 'screenshot_orders_hidden';

    private const SESSION_DELIVERY = 'screenshot_orders_delivery';

    public function __construct(
        private readonly OrderRepository $orderRepository,
        private readonly RozetkaSellerApiClient $rozetkaApiClient,
        private readonly RozetkaOrderPaymentResolver $rozetkaPaymentResolver,
    ) {
    }

    #[Route('/orders', name: 'screenshot_orders', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $from = (new DateTimeImmutable('today'))->modify('-2 months');
        $session = $request->getSession();
        $hidden = $this->stringList($session->get(self::SESSION_HIDDEN, []));
        $overrides = $this->deliveryMap($session->get(self::SESSION_DELIVERY, []));

        $rows = [];
        $apiError = null;

        foreach ($this->orderRepository->findCreatedSince($from) as $order) {
            if ($this->isLocalCanceled($order)) {
                continue;
            }
            $row = $this->presentLocal($order);
            if (in_array($row['key'], $hidden, true)) {
                continue;
            }
            $rows[] = $this->applyOverride($row, $overrides);
        }

        if ($this->rozetkaApiClient->isConfigured()) {
            try {
                $to = new DateTimeImmutable('today');
                $rozetkaOrders = $this->rozetkaApiClient->fetchOrdersCreatedBetween(
                    $from,
                    $to,
                    20,
                    100,
                    'user,delivery,status_data,seller_comment',
                );
                foreach ($rozetkaOrders as $apiOrder) {
                    if ($this->isRozetkaCanceled($apiOrder)) {
                        continue;
                    }
                    $row = $this->presentRozetka($apiOrder);
                    if ($row['key'] === 'rz:0' || in_array($row['key'], $hidden, true)) {
                        continue;
                    }
                    $rows[] = $this->applyOverride($row, $overrides);
                }
            } catch (\Throwable $e) {
                $apiError = $e->getMessage();
            }
        } else {
            $apiError = 'Rozetka API не налаштовано. '
                . 'Показано лише наші замовлення.';
        }

        usort(
            $rows,
            static fn (array $a, array $b): int => strcmp((string) $b['created'], (string) $a['created']),
        );

        return $this->render('admin2/screenshot_orders/index.html.twig', [
            'rows'     => $rows,
            'apiError' => $apiError,
            'from'     => $from,
        ]);
    }

    #[Route('/orders/hide', name: 'screenshot_orders_hide', methods: ['POST'])]
    public function hide(Request $request): Response
    {
        $wantsJson = $request->isXmlHttpRequest()
            || str_contains((string) $request->headers->get('Accept'), 'application/json');

        if (! $this->isCsrfTokenValid('screenshot_orders', (string) $request->request->get('_token'))) {
            if ($wantsJson) {
                return new JsonResponse(['ok' => false, 'error' => 'CSRF invalid'], 403);
            }
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('screenshot_orders');
        }

        $key = trim((string) $request->request->get('key', ''));
        if ($key !== '') {
            $session = $request->getSession();
            $hidden = $this->stringList($session->get(self::SESSION_HIDDEN, []));
            if (! in_array($key, $hidden, true)) {
                $hidden[] = $key;
            }
            $session->set(self::SESSION_HIDDEN, $hidden);
        }

        if ($wantsJson) {
            return new JsonResponse(['ok' => true]);
        }

        return $this->redirectToRoute('screenshot_orders');
    }

    #[Route('/orders/delivery', name: 'screenshot_orders_delivery', methods: ['POST'])]
    public function delivery(Request $request): Response
    {
        $wantsJson = $request->isXmlHttpRequest()
            || str_contains((string) $request->headers->get('Accept'), 'application/json');

        if (! $this->isCsrfTokenValid('screenshot_orders', (string) $request->request->get('_token'))) {
            if ($wantsJson) {
                return new JsonResponse(['ok' => false, 'error' => 'CSRF invalid'], 403);
            }
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('screenshot_orders');
        }

        $key = trim((string) $request->request->get('key', ''));
        $type = (string) $request->request->get('delivery_type', '');
        $ttn = trim((string) $request->request->get('ttn', ''));

        if ($key === '' || ! in_array($type, ['pickup', 'address', 'ttn'], true)) {
            if ($wantsJson) {
                return new JsonResponse(['ok' => false, 'error' => 'Оберіть тип доставки.'], 400);
            }
            $this->addFlash('error', 'Оберіть тип доставки.');

            return $this->redirectToRoute('screenshot_orders');
        }

        if ($type === 'ttn' && $ttn === '') {
            if ($wantsJson) {
                return new JsonResponse(['ok' => false, 'error' => 'Вкажіть ТТН.'], 400);
            }
            $this->addFlash('error', 'Вкажіть ТТН.');

            return $this->redirectToRoute('screenshot_orders');
        }

        $session = $request->getSession();
        $overrides = $this->deliveryMap($session->get(self::SESSION_DELIVERY, []));
        $savedTtn = $type === 'ttn' ? $ttn : '';
        $overrides[$key] = [
            'type' => $type,
            'ttn'  => $savedTtn,
        ];
        $session->set(self::SESSION_DELIVERY, $overrides);

        $label = match ($type) {
            'pickup'  => 'Самовивіз',
            'address' => 'Доставка на адресу',
            default   => 'ТТН: ' . $savedTtn,
        };

        if ($wantsJson) {
            return new JsonResponse([
                'ok'       => true,
                'key'      => $key,
                'type'     => $type,
                'ttn'      => $savedTtn,
                'delivery' => $label,
            ]);
        }

        return $this->redirectToRoute('screenshot_orders');
    }

    /**
     * @return array{
     *     key: string,
     *     number: string,
     *     name: string,
     *     phone: string,
     *     phoneMasked: string,
     *     delivery: string,
     *     deliveryType: string,
     *     ttn: string,
     *     paid: bool,
     *     created: string,
     *     createdLabel: string
     * }
     */
    private function presentLocal(Order $order): array
    {
        $phone = $this->normalizePhone($order->getPhone());
        $ttn = trim((string) ($order->getTtn() ?? ''));
        $created = $order->getCreatedAt();

        return [
            'key'          => 'local:' . ($order->getId() ?? 0),
            'number'       => $order->getOrderNumber(),
            'name'         => trim($order->getName() . ' ' . (string) $order->getSurname()),
            'phone'        => $phone['full'],
            'phoneMasked'  => $phone['masked'],
            'delivery'     => $ttn !== '' ? $ttn : '—',
            'deliveryType' => $ttn !== '' ? 'ttn' : '',
            'ttn'          => $ttn,
            'paid'         => $order->getPaymentStatus(),
            'created'      => $created->format('Y-m-d H:i:s'),
            'createdLabel' => $created->format('d.m.Y H:i'),
        ];
    }

    /**
     * @param array<string, mixed> $apiOrder
     *
     * @return array{
     *     key: string,
     *     number: string,
     *     name: string,
     *     phone: string,
     *     phoneMasked: string,
     *     delivery: string,
     *     deliveryType: string,
     *     ttn: string,
     *     paid: bool,
     *     created: string,
     *     createdLabel: string
     * }
     */
    private function presentRozetka(array $apiOrder): array
    {
        $id = (int) ($apiOrder['id'] ?? 0);
        $delivery = is_array($apiOrder['delivery'] ?? null) ? $apiOrder['delivery'] : [];
        $user = is_array($apiOrder['user'] ?? null) ? $apiOrder['user'] : [];
        $name = trim((string) (
            $delivery['recipient_title']
            ?? $user['contact_fio']
            ?? $user['title']
            ?? ''
        ));
        $phone = $this->normalizePhone((string) ($apiOrder['user_phone'] ?? $user['phone'] ?? ''));
        $ttn = trim((string) ($apiOrder['ttn'] ?? ''));
        $created = (string) ($apiOrder['created'] ?? '');
        $createdLabel = $this->formatCreatedLabel($created);

        return [
            'key'          => 'rz:' . $id,
            'number'       => (string) $id,
            'name'         => $name !== '' ? $name : '—',
            'phone'        => $phone['full'],
            'phoneMasked'  => $phone['masked'],
            'delivery'     => $ttn !== '' ? $ttn : '—',
            'deliveryType' => $ttn !== '' ? 'ttn' : '',
            'ttn'          => $ttn,
            'paid'         => $this->rozetkaPaymentResolver->isPaid($apiOrder),
            'created'      => $created,
            'createdLabel' => $createdLabel,
        ];
    }

    private function isLocalCanceled(Order $order): bool
    {
        return in_array($order->getStatus(), [
            Order::CANCELED_NOT_CONFIRMED,
            Order::CANCELED_NO_PRODUCT,
            Order::CANCELED_NOT_PICKED_UP,
        ], true);
    }

    /**
     * @param array<string, mixed> $apiOrder
     */
    private function isRozetkaCanceled(array $apiOrder): bool
    {
        if ((int) ($apiOrder['status_group'] ?? 0) === 3) {
            return true;
        }

        $statusId = (int) ($apiOrder['status'] ?? 0);

        return $statusId >= 13 && $statusId <= 25;
    }

    private function formatCreatedLabel(string $created): string
    {
        $created = trim($created);
        if ($created === '') {
            return '—';
        }

        try {
            return (new DateTimeImmutable($created))->format('d.m.Y H:i');
        } catch (\Exception) {
            return $created;
        }
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, array{type: string, ttn: string}> $overrides
     *
     * @return array<string, mixed>
     */
    private function applyOverride(array $row, array $overrides): array
    {
        $override = $overrides[$row['key']] ?? null;
        if (! is_array($override)) {
            return $row;
        }

        $type = $override['type'];
        $ttn = trim($override['ttn']);
        $row['deliveryType'] = $type;
        $row['ttn'] = $ttn;
        $row['delivery'] = match ($type) {
            'pickup'  => 'Самовивіз',
            'address' => 'Доставка на адресу',
            'ttn'     => $ttn !== '' ? 'ТТН: ' . $ttn : '—',
            default   => $row['delivery'],
        };

        return $row;
    }

    /**
     * @return array{full: string, masked: string}
     */
    private function normalizePhone(string $phone): array
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '380') && strlen($digits) >= 12) {
            $full = '+' . substr($digits, 0, 12);
        } elseif (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $full = '+38' . $digits;
        } elseif ($digits !== '') {
            $full = '+' . $digits;
        } else {
            return ['full' => '', 'masked' => '—'];
        }

        $prefix = str_starts_with($full, '+380') ? '+380' : substr($full, 0, min(4, strlen($full)));
        $restLen = max(0, strlen($full) - strlen($prefix));

        return [
            'full'   => $full,
            'masked' => $prefix . str_repeat('*', $restLen),
        ];
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $items = [];
        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @return array<string, array{type: string, ttn: string}>
     */
    private function deliveryMap(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $map = [];
        foreach ($value as $key => $item) {
            if (! is_string($key) || ! is_array($item)) {
                continue;
            }
            $map[$key] = [
                'type' => (string) ($item['type'] ?? ''),
                'ttn'  => (string) ($item['ttn'] ?? ''),
            ];
        }

        return $map;
    }
}
