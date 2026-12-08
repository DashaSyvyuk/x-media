<?php

namespace App\Controller;

use App\Repository\CategoryRepository;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Repository\SettingRepository;
use App\Repository\UserRepository;
use App\Service\SignUp\SignUpAntiBotGuard;
use Carbon\Carbon;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class SignUpController extends BaseController
{
    public function __construct(
        private readonly CategoryRepository $categoryRepository,
        private readonly SettingRepository $settingRepository,
        private readonly UserRepository $userRepository,
        private readonly OrderRepository $orderRepository,
        private readonly ProductRepository $productRepository,
        private readonly SignUpAntiBotGuard $signUpAntiBotGuard,
    ) {
        parent::__construct($this->categoryRepository, $this->settingRepository, $this->productRepository);
    }

    public function index(Request $request): Response
    {
        return $this->renderTemplate($request, 'sign_up/index.html.twig', [
            'honeypotField' => $this->signUpAntiBotGuard->honeypotFieldName(),
        ]);
    }

    public function post(Request $request, MailerInterface $mailer): Response
    {
        $guard = $this->signUpAntiBotGuard->validate($request);
        if ($guard['ok'] === false) {
            if ($guard['silent']) {
                return new Response(json_encode(['success' => true]));
            }

            return new Response(json_encode([
                'error' => $guard['error'],
            ]));
        }

        $email = trim((string) $request->request->get('email'));
        if ($this->userRepository->findOneBy(['email' => $email])) {
            return new Response(json_encode([
                'error' => 'Email already exists',
            ]));
        }

        $uuid = Uuid::uuid4()->toString();

        $user = $this->userRepository->create([
            'email'     => $email,
            'name'      => trim((string) $request->request->get('name')),
            'surname'   => trim((string) $request->request->get('surname')),
            'phone'     => trim((string) $request->request->get('phone')),
            'password'  => (string) $request->request->get('password'),
            'confirmed' => false,
            'hash'      => $uuid,
            'expiredAt' => Carbon::now()->addHour(),
        ]);

        $this->signUpAntiBotGuard->registerSuccessfulAttempt($request);

        $orders = $this->orderRepository->findBy(['email' => $email]);

        foreach ($orders as $order) {
            $order->setUser($user);
            $this->orderRepository->update($order);
        }

        $link = sprintf('%s/confirm-email?hash=%s', $request->getHost(), $uuid);

        $message = (new Email())
            ->subject('Підтвердження email')
            ->from('x-media@x-media.com.ua')
            ->to($email)
            ->html(
                $this->renderView(
                    'emails/confirm-email.html.twig',
                    ['link' => $link]
                ),
            );

        $mailer->send($message);

        return new Response(json_encode([
            'success' => true,
        ]));
    }
}
