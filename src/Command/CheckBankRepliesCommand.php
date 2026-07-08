<?php

namespace App\Command;

use App\Entity\Ticket;
use App\Repository\TicketRepository;
use App\Service\TicketValidationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Webklex\PHPIMAP\ClientManager;

#[AsCommand(name: 'app:check-bank-replies', description: 'Lit les réponses de la banque par IMAP et valide les tickets confirmés')]
class CheckBankRepliesCommand extends Command
{
    public function __construct(
        private ParameterBagInterface $parameterBag,
        private TicketRepository $ticketRepository,
        private TicketValidationService $validationService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $cm = new ClientManager();
        $client = $cm->make([
            'host' => $this->parameterBag->get('imap_host'),
            'port' => $this->parameterBag->get('imap_port'),
            'encryption' => $this->parameterBag->get('imap_encryption'),
            'validate_cert' => true,
            'protocol' => 'imap',
            'username' => $this->parameterBag->get('imap_username'),
            'password' => $this->parameterBag->get('imap_password'),
        ]);

        $client->connect();
        $inbox = $client->getFolder('INBOX');

        $messages = $inbox->query()->unseen()->get();

        $output->writeln(sprintf('%d email(s) non lu(s) trouvé(s).', $messages->count()));

        foreach ($messages as $message) {
            $subject = (string) $message->getSubject();

            if (!preg_match('/#(\d+)/', $subject, $matches)) {
                continue;
            }

            $ticketId = (int) $matches[1];
            $ticket = $this->ticketRepository->find($ticketId);

            if (!$ticket || $ticket->getStatut() !== Ticket::STATUT_ATTENTE_REPONSE_BANQUE) {
                continue;
            }

            $body = strip_tags((string) $message->getTextBody());

            if (preg_match('/\bok\b/i', $body)) {
                $this->validationService->validate($ticket, 'banque (IMAP auto)');
                $output->writeln(sprintf('Ticket #%d validé automatiquement.', $ticketId));
            } else {
                $this->validationService->alertInterlocuteurAmbiguousReply($ticket, $body);
                $output->writeln(sprintf('Ticket #%d : réponse ambiguë, interlocuteur alerté.', $ticketId));
            }

            $message->setFlag('Seen');
        }

        return Command::SUCCESS;
    }
}