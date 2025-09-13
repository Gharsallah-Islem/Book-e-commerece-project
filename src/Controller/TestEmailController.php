<?php

namespace App\Controller;

use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Annotation\Route;

class TestEmailController extends AbstractController
{
    #[Route('/test-email', name: 'app_test_email')]
    public function sendTestEmail(MailerInterface $mailer, LoggerInterface $logger): Response
    {
        $email = (new Email())
            ->from('achrefbenbelgacem2@gmail.com')
            ->to('islemgharsallah86@gmail.com') // Replace with a real email address to test
            ->subject('Test Email from Book Ecommerce')
            ->text('This is a test email to verify email sending from Book Ecommerce.')
            ->html('
                <div style="font-family: Arial, sans-serif; padding: 20px; background-color: #f9f9f9;">
                    <h2 style="color: #4c1d95;">Test Email</h2>
                    <p>This is a test email to verify that email sending is working correctly in the Book Ecommerce application.</p>
                    <p>If you received this, the email configuration is successful!</p>
                    <p>Best regards,<br>Book Ecommerce Team</p>
                </div>
            ');

        try {
            $mailer->send($email);
            $logger->info('Test email sent successfully to {to}', ['to' => 'islemgharsallah86@gmail.com']);
            return new Response('Test email sent successfully! Check the recipient inbox.');
        } catch (TransportExceptionInterface $e) {
            $logger->error('Failed to send test email: {error}', ['error' => $e->getMessage()]);
            return new Response('Failed to send email: ' . $e->getMessage(), 500);
        }
    }
}
