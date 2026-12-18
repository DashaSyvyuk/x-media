<?php

namespace App\Controller\Admin2;

use App\Entity\Card;
use App\Entity\CardOperation;
use App\Form\Admin2\CardType;
use App\Repository\CardOperationRepository;
use App\Repository\CardRepository;
use App\Service\Admin2\NbpExchangeRateService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Security("is_granted('ROLE_ADMIN')")]
final class CardsController extends AbstractController
{
    public function __construct(
        private readonly CardRepository $cardRepository,
        private readonly CardOperationRepository $operationRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly NbpExchangeRateService $exchangeRateService,
    ) {
    }

    #[Route('/admin/cards', name: 'admin2_cards', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin2/cards/index.html.twig', [
            'cards' => $this->cardRepository->findAllWithActiveOperationCounts(),
        ]);
    }

    #[Route('/admin/cards/all-operations', name: 'admin2_cards_all_operations', methods: ['GET'])]
    public function allOperations(): Response
    {
        $operations = $this->operationRepository->findAllOrderedDesc();

        return $this->render('admin2/cards/all_operations.html.twig', [
            'operations'  => $operations,
            'plnUahRate'  => $this->exchangeRateService->getPlnToUahRate(),
            'activeTotal' => $this->sumActiveAmounts($operations),
        ]);
    }

    #[Route('/admin/cards/create', name: 'admin2_cards_store', methods: ['POST'])]
    public function store(Request $request): Response
    {
        return $this->handleCardSave($request, new Card(), false);
    }

    #[Route(
        '/admin/cards/{id}/update',
        name: 'admin2_cards_update',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function update(Request $request, int $id): Response
    {
        $card = $this->cardRepository->find($id);
        if (! $card instanceof Card) {
            throw $this->createNotFoundException('Картку не знайдено.');
        }

        return $this->handleCardSave($request, $card, true);
    }

    #[Route(
        '/admin/cards/{id}/delete',
        name: 'admin2_cards_delete',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function delete(Request $request, int $id): Response
    {
        if (! $this->isCsrfTokenValid('admin2_card', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_cards');
        }

        $card = $this->cardRepository->find($id);
        if ($card instanceof Card) {
            $title = $card->getTitle();
            $this->entityManager->remove($card);
            $this->entityManager->flush();
            $this->addFlash('success', sprintf('Картку «%s» видалено.', $title));
        }

        return $this->redirectToRoute('admin2_cards');
    }

    #[Route('/admin/cards/{id}', name: 'admin2_cards_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id): Response
    {
        $card = $this->cardRepository->find($id);
        if (! $card instanceof Card) {
            throw $this->createNotFoundException('Картку не знайдено.');
        }

        $months = $this->operationRepository->findGroupedByMonth($card);
        $flat   = [];
        foreach ($months as $ops) {
            foreach ($ops as $op) {
                $flat[] = $op;
            }
        }

        return $this->render('admin2/cards/show.html.twig', [
            'card'        => $card,
            'months'      => $months,
            'plnUahRate'  => $this->exchangeRateService->getPlnToUahRate(),
            'activeTotal' => $this->sumActiveAmounts($flat),
        ]);
    }

    private function handleCardSave(Request $request, Card $card, bool $isEdit): Response
    {
        if (! $this->isCsrfTokenValid('admin2_card', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_cards');
        }

        $form = $this->createForm(CardType::class, $card);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (! $isEdit) {
                $this->entityManager->persist($card);
            }

            $this->entityManager->flush();
            $this->addFlash('success', $isEdit
                ? sprintf('Картку «%s» збережено.', $card->getTitle())
                : sprintf('Картку «%s» створено.', $card->getTitle()));
        } else {
            $this->addFlash('error', 'Перевірте правильність полів картки.');
        }

        return $this->redirectToRoute('admin2_cards');
    }

    /**
     * @param CardOperation[] $operations
     */
    private function sumActiveAmounts(array $operations): float
    {
        $total = 0.0;
        foreach ($operations as $op) {
            if (! $op->isDone()) {
                $total += $op->getAmountFloat();
            }
        }

        return $total;
    }

    // ---------- Operations CRUD ----------

    #[Route(
        '/admin/cards/{id}/operations',
        name: 'admin2_cards_operations_store',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function storeOperation(Request $request, int $id): Response
    {
        $card = $this->cardRepository->find($id);
        if (! $card instanceof Card) {
            throw $this->createNotFoundException();
        }

        if (! $this->isCsrfTokenValid('admin2_card_op', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_cards');
        }

        $amount = (string) $request->request->get('amount', '0');
        $note   = (string) $request->request->get('note', '');

        $op = new CardOperation();
        $op->setCard($card);
        $op->setAmount($amount);
        $op->setNote($note ?: null);
        $op->setOperatedAt(new DateTime());

        $this->entityManager->persist($op);
        $this->entityManager->flush();

        $this->addFlash('success', 'Операцію додано.');

        return $this->redirectToRoute('admin2_cards_show', ['id' => $id]);
    }

    #[Route(
        '/admin/cards/operations/{opId}/edit',
        name: 'admin2_cards_operations_update',
        methods: ['POST'],
        requirements: ['opId' => '\d+'],
    )]
    public function updateOperation(Request $request, int $opId): Response
    {
        $op = $this->operationRepository->find($opId);
        if (! $op instanceof CardOperation) {
            throw $this->createNotFoundException();
        }

        if (! $this->isCsrfTokenValid('admin2_card_op', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_cards_show', ['id' => $op->getCard()->getId()]);
        }

        $op->setAmount((string) $request->request->get('amount', $op->getAmount()));
        $op->setNote((string) $request->request->get('note', '') ?: null);

        $dateStr = (string) $request->request->get('operated_at', '');
        if ($dateStr !== '') {
            $parsed = DateTime::createFromFormat('Y-m-d', $dateStr);
            if ($parsed instanceof DateTime) {
                $op->setOperatedAt($parsed);
            }
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'Операцію збережено.');

        return $this->redirectToRoute('admin2_cards_show', ['id' => $op->getCard()->getId()]);
    }

    #[Route(
        '/admin/cards/operations/{opId}/done',
        name: 'admin2_cards_operations_done',
        methods: ['POST'],
        requirements: ['opId' => '\d+'],
    )]
    public function doneOperation(Request $request, int $opId): Response
    {
        $op = $this->operationRepository->find($opId);
        if (! $op instanceof CardOperation) {
            throw $this->createNotFoundException();
        }

        if (! $this->isCsrfTokenValid('admin2_card_op', (string) $request->request->get('_token'))) {
            return new JsonResponse(['ok' => false], 400);
        }

        $op->setIsDone(! $op->isDone());
        $this->entityManager->flush();

        return new JsonResponse(['ok' => true, 'done' => $op->isDone()]);
    }

    #[Route(
        '/admin/cards/operations/{opId}/delete',
        name: 'admin2_cards_operations_delete',
        methods: ['POST'],
        requirements: ['opId' => '\d+'],
    )]
    public function deleteOperation(Request $request, int $opId): Response
    {
        $op = $this->operationRepository->find($opId);
        if (! $op instanceof CardOperation) {
            throw $this->createNotFoundException();
        }

        if (! $this->isCsrfTokenValid('admin2_card_op', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_cards_show', ['id' => $op->getCard()->getId()]);
        }

        $cardId = $op->getCard()->getId();
        $this->entityManager->remove($op);
        $this->entityManager->flush();
        $this->addFlash('success', 'Операцію видалено.');

        return $this->redirectToRoute('admin2_cards_show', ['id' => $cardId]);
    }
}
