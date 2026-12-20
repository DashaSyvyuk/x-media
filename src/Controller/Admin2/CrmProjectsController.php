<?php

namespace App\Controller\Admin2;

use App\Entity\CrmProject;
use App\Entity\CrmProjectCredential;
use App\Entity\CrmProjectPayment;
use App\Repository\CrmProjectCredentialRepository;
use App\Repository\CrmProjectPaymentRepository;
use App\Repository\CrmProjectRepository;
use DateTime;
use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Security;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Security("is_granted('ROLE_SUPER_ADMIN')")]
class CrmProjectsController extends AbstractController
{
    public function __construct(
        private readonly CrmProjectRepository $projectRepository,
        private readonly CrmProjectCredentialRepository $credentialRepository,
        private readonly CrmProjectPaymentRepository $paymentRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/admin/projects', name: 'admin2_projects', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin2/projects/index.html.twig', [
            'projects' => $this->projectRepository->findAllOrdered(),
        ]);
    }

    #[Route('/admin/projects', name: 'admin2_projects_store', methods: ['POST'])]
    public function store(Request $request): Response
    {
        if (! $this->isCsrfTokenValid('admin2_projects', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_projects');
        }

        $project = new CrmProject();
        if (! $this->applyProjectRequest($request, $project)) {
            return $this->redirectToRoute('admin2_projects');
        }

        $this->entityManager->persist($project);
        $this->entityManager->flush();
        $this->addFlash('success', sprintf('Проєкт «%s» створено.', $project->getTitle()));

        return $this->redirectToRoute('admin2_projects_show', ['id' => $project->getId()]);
    }

    #[Route('/admin/projects/{id}', name: 'admin2_projects_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id): Response
    {
        $project = $this->projectRepository->find($id);
        if (! $project instanceof CrmProject) {
            throw $this->createNotFoundException('Проєкт не знайдено.');
        }

        return $this->render('admin2/projects/show.html.twig', [
            'project' => $project,
        ]);
    }

    #[Route(
        '/admin/projects/{id}/update',
        name: 'admin2_projects_update',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function update(Request $request, int $id): Response
    {
        if (! $this->isCsrfTokenValid('admin2_projects', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_projects');
        }

        $project = $this->projectRepository->find($id);
        if (! $project instanceof CrmProject) {
            throw $this->createNotFoundException('Проєкт не знайдено.');
        }

        if (! $this->applyProjectRequest($request, $project)) {
            return $this->redirectToRoute('admin2_projects_show', ['id' => $id]);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'Проєкт збережено.');

        return $this->redirectToRoute('admin2_projects_show', ['id' => $id]);
    }

    #[Route(
        '/admin/projects/{id}/delete',
        name: 'admin2_projects_delete',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function delete(Request $request, int $id): Response
    {
        if (! $this->isCsrfTokenValid('admin2_projects', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_projects');
        }

        $project = $this->projectRepository->find($id);
        if ($project instanceof CrmProject) {
            $title = $project->getTitle();
            $this->entityManager->remove($project);
            $this->entityManager->flush();
            $this->addFlash('success', sprintf('Проєкт «%s» видалено.', $title));
        }

        return $this->redirectToRoute('admin2_projects');
    }

    #[Route(
        '/admin/projects/{id}/credentials',
        name: 'admin2_projects_credentials_store',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function storeCredential(Request $request, int $id): Response
    {
        $project = $this->requireProject($id);
        if (! $this->isCsrfTokenValid('admin2_projects', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_projects_show', ['id' => $id]);
        }

        $credential = new CrmProjectCredential();
        $credential->setProject($project);
        if (! $this->applyCredentialRequest($request, $credential)) {
            return $this->redirectToRoute('admin2_projects_show', ['id' => $id]);
        }

        $credential->setPosition($project->getCredentials()->count());
        $this->entityManager->persist($credential);
        $this->entityManager->flush();
        $this->addFlash('success', 'Креди збережено.');

        return $this->redirectToRoute('admin2_projects_show', ['id' => $id]);
    }

    #[Route(
        '/admin/projects/credentials/{id}/update',
        name: 'admin2_projects_credentials_update',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function updateCredential(Request $request, int $id): Response
    {
        $credential = $this->credentialRepository->find($id);
        if (! $credential instanceof CrmProjectCredential) {
            throw $this->createNotFoundException('Креди не знайдено.');
        }

        $projectId = (int) $credential->getProject()?->getId();
        if (! $this->isCsrfTokenValid('admin2_projects', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_projects_show', ['id' => $projectId]);
        }

        if (! $this->applyCredentialRequest($request, $credential)) {
            return $this->redirectToRoute('admin2_projects_show', ['id' => $projectId]);
        }

        $this->entityManager->flush();
        $this->addFlash('success', 'Креди оновлено.');

        return $this->redirectToRoute('admin2_projects_show', ['id' => $projectId]);
    }

    #[Route(
        '/admin/projects/credentials/{id}/delete',
        name: 'admin2_projects_credentials_delete',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function deleteCredential(Request $request, int $id): Response
    {
        $credential = $this->credentialRepository->find($id);
        if (! $credential instanceof CrmProjectCredential) {
            throw $this->createNotFoundException('Креди не знайдено.');
        }

        $projectId = (int) $credential->getProject()?->getId();
        if (! $this->isCsrfTokenValid('admin2_projects', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_projects_show', ['id' => $projectId]);
        }

        $this->entityManager->remove($credential);
        $this->entityManager->flush();
        $this->addFlash('success', 'Креди видалено.');

        return $this->redirectToRoute('admin2_projects_show', ['id' => $projectId]);
    }

    #[Route(
        '/admin/projects/{id}/payments',
        name: 'admin2_projects_payments_store',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function storePayment(Request $request, int $id): Response
    {
        $project = $this->requireProject($id);
        if (! $this->isCsrfTokenValid('admin2_projects', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_projects_show', ['id' => $id]);
        }

        $payment = new CrmProjectPayment();
        $payment->setProject($project);
        if (! $this->applyPaymentRequest($request, $payment, $project)) {
            return $this->redirectToRoute('admin2_projects_show', ['id' => $id]);
        }

        $this->entityManager->persist($payment);
        $this->entityManager->flush();
        $this->addFlash('success', 'Оплату додано.');

        return $this->redirectToRoute('admin2_projects_show', ['id' => $id]);
    }

    #[Route(
        '/admin/projects/payments/{id}/delete',
        name: 'admin2_projects_payments_delete',
        methods: ['POST'],
        requirements: ['id' => '\d+'],
    )]
    public function deletePayment(Request $request, int $id): Response
    {
        $payment = $this->paymentRepository->find($id);
        if (! $payment instanceof CrmProjectPayment) {
            throw $this->createNotFoundException('Оплату не знайдено.');
        }

        $projectId = (int) $payment->getProject()?->getId();
        if (! $this->isCsrfTokenValid('admin2_projects', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Невірний CSRF-токен.');

            return $this->redirectToRoute('admin2_projects_show', ['id' => $projectId]);
        }

        $this->entityManager->remove($payment);
        $this->entityManager->flush();
        $this->addFlash('success', 'Оплату видалено.');

        return $this->redirectToRoute('admin2_projects_show', ['id' => $projectId]);
    }

    private function requireProject(int $id): CrmProject
    {
        $project = $this->projectRepository->find($id);
        if (! $project instanceof CrmProject) {
            throw $this->createNotFoundException('Проєкт не знайдено.');
        }

        return $project;
    }

    private function applyProjectRequest(Request $request, CrmProject $project): bool
    {
        $title = trim((string) $request->request->get('title', ''));
        if ($title === '') {
            $this->addFlash('error', 'Вкажіть назву проєкту.');

            return false;
        }

        $project->setTitle($title);
        $project->setClientName((string) $request->request->get('client_name', ''));
        $project->setUrl((string) $request->request->get('url', ''));
        $project->setNotes((string) $request->request->get('notes', ''));
        $project->setIsActive($request->request->getBoolean('is_active', true));
        $project->setCardColor((string) $request->request->get('card_color', CrmProject::DEFAULT_CARD_COLOR));

        $subRaw = $request->request->get('subscription_amount', 0);
        $devRaw = $request->request->get('development_price', 0);
        $project->setSubscriptionAmount(is_numeric($subRaw) ? (float) $subRaw : 0.0);
        $project->setDevelopmentPrice(is_numeric($devRaw) ? (float) $devRaw : 0.0);

        $hostedRaw = trim((string) $request->request->get('hosted_until', ''));
        if ($hostedRaw === '') {
            $project->setHostedUntil(null);
        } else {
            $date = DateTime::createFromFormat('Y-m-d', $hostedRaw);
            if ($date === false) {
                $this->addFlash('error', 'Некоректна дата оплати хостингу.');

                return false;
            }
            $project->setHostedUntil($date);
        }

        return true;
    }

    private function applyCredentialRequest(Request $request, CrmProjectCredential $credential): bool
    {
        $title = trim((string) $request->request->get('title', ''));
        if ($title === '') {
            $this->addFlash('error', 'Вкажіть назву кредів.');

            return false;
        }

        $credential->setTitle($title);
        $credential->setLogin((string) $request->request->get('login', ''));
        $credential->setSecret((string) $request->request->get('secret', ''));
        $credential->setUrl((string) $request->request->get('url', ''));
        $credential->setNotes((string) $request->request->get('notes', ''));

        return true;
    }

    private function applyPaymentRequest(Request $request, CrmProjectPayment $payment, CrmProject $project): bool
    {
        $kind = (string) $request->request->get('kind', CrmProjectPayment::KIND_SUBSCRIPTION);
        if (! in_array($kind, CrmProjectPayment::KINDS, true)) {
            $this->addFlash('error', 'Некоректний тип оплати.');

            return false;
        }

        $amountRaw = $request->request->get('amount');
        if ($amountRaw === null || $amountRaw === '' || ! is_numeric($amountRaw) || (float) $amountRaw < 0) {
            $this->addFlash('error', 'Вкажіть суму оплати.');

            return false;
        }

        $paidRaw = trim((string) $request->request->get('paid_at', ''));
        $paidAt = DateTime::createFromFormat('Y-m-d', $paidRaw) ?: null;
        if (! $paidAt instanceof DateTimeInterface) {
            $this->addFlash('error', 'Вкажіть дату оплати.');

            return false;
        }

        $payment->setKind($kind);
        $payment->setAmount((float) $amountRaw);
        $payment->setPaidAt($paidAt);
        $payment->setNote((string) $request->request->get('note', ''));

        $coversRaw = trim((string) $request->request->get('covers_until', ''));
        if ($kind === CrmProjectPayment::KIND_SUBSCRIPTION && $coversRaw !== '') {
            $covers = DateTime::createFromFormat('Y-m-d', $coversRaw);
            if ($covers === false) {
                $this->addFlash('error', 'Некоректна дата «оплачено до».');

                return false;
            }
            $payment->setCoversUntil($covers);

            $current = $project->getHostedUntil();
            if ($current === null || $covers > $current) {
                $project->setHostedUntil($covers);
            }
        } else {
            $payment->setCoversUntil(null);
        }

        return true;
    }
}
