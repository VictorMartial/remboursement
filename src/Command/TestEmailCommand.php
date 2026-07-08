<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

#[AsCommand(name: 'app:test-email', description: 'Tester l\'envoi d\'email')]
class TestEmailCommand extends Command
{
    private string $appEmailFrom;
    private string $appEmailReplyTo;
    private string $bankEmail;

    public function __construct(
        private MailerInterface $mailer,
        private ParameterBagInterface $parameterBag
    ) {
        parent::__construct();
        
        // Récupération des paramètres
        $this->appEmailFrom = $this->parameterBag->get('app_email_from');
        $this->appEmailReplyTo = $this->parameterBag->get('app_email_reply_to');
        $this->bankEmail = $this->parameterBag->get('bank_email');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $email = (new Email())
                ->from($this->appEmailFrom)
                ->to($this->bankEmail)
                ->replyTo($this->appEmailReplyTo)
                ->subject('Test Email - Système de remboursement')
                ->html('<h2>✅ Test réussi</h2><p>L\'email fonctionne correctement !</p>');

            $this->mailer->send($email);

            $output->writeln('✅ Email de test envoyé avec succès !');
            $output->writeln('📧 De : ' . $this->appEmailFrom);
            $output->writeln('📧 À : ' . $this->bankEmail);
            $output->writeln('📧 Répondre à : ' . $this->appEmailReplyTo);
            
            return Command::SUCCESS;
        } catch (\Exception $e) {
            $output->writeln('❌ Erreur : ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}