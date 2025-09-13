<?php

namespace App\Security;

use App\Entity\User;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class EmailVerifier
{
    private VerifyEmailHelperInterface $verifyEmailHelper;
    private MailerInterface $mailer;

    private \Twig\Environment $twig;

    public function __construct(
        VerifyEmailHelperInterface $verifyEmailHelper,
        MailerInterface $mailer,
        \Twig\Environment $twig
    ) {
        $this->verifyEmailHelper = $verifyEmailHelper;
        $this->mailer = $mailer;
        $this->twig = $twig;
    }

    public function sendEmailConfirmation(string $verifyEmailRouteName, User $user, string $userEmail): void
    {
        $signatureComponents = $this->verifyEmailHelper->generateSignature(
            $verifyEmailRouteName,
            $user->getId(),
            $userEmail,
            ['id' => $user->getId()]
        );

        $emailContent = $this->twig->render('registration/confirmation_email.html.twig', [
            'signedUrl' => $signatureComponents->getSignedUrl(),
            'expiresAtMessageKey' => 'hours',
            'expiresAtMessageData' => ['%count%' => 24], // Assuming 24-hour expiration
        ]);

        $email = (new Email())
            ->from('achrefbenbelgacem2@gmail.com')
            ->to($userEmail)
            ->subject('Please Confirm Your Email - Book Ecommerce')
            ->html($emailContent);

        $this->mailer->send($email);
    }

    public function handleEmailConfirmation(Request $request, User $user): void
    {
        try {
            $this->verifyEmailHelper->validateEmailConfirmationFromRequest($request->getUri(), $user->getId(), $user->getEmail());
            $user->setIsConfirmed(true);
        } catch (VerifyEmailExceptionInterface $e) {
            throw new \LogicException($e->getReason());
        }
    }
}
