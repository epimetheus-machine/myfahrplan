<?php

namespace App\Command;

use App\Account\EmailAlreadyTakenException;
use App\Account\Registrar;
use App\Form\Model\RegistrationData;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(
    name: 'app:user:create',
    description: 'Creates a user account, e.g. the first admin of a new instance',
    help: <<<'HELP'
        The password is asked interactively, so it does not end up in the shell history:

          <info>php %command.full_name% admin@example.org "Jane Admin" --admin</info>
        HELP,
)]
final class CreateUserCommand
{
    public function __construct(
        private readonly Registrar $registrar,
        private readonly ValidatorInterface $validator,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Email address, used to log in')] string $email,
        #[Argument('Name shown to other users')] string $displayName,
        #[Option('Give the user admin rights')] bool $admin = false,
    ): int {
        $data = new RegistrationData();
        $data->email = $email;
        $data->displayName = $displayName;

        $question = new Question('Password (at least 10 characters)');
        $question->setHidden(true);
        $question->setHiddenFallback(false);
        $password = $io->askQuestion($question);
        $data->plainPassword = \is_string($password) ? $password : '';

        $violations = $this->validator->validate($data);
        if (\count($violations) > 0) {
            foreach ($violations as $violation) {
                $io->error(\sprintf('%s: %s', $violation->getPropertyPath(), $violation->getMessage()));
            }

            return Command::INVALID;
        }

        try {
            // The admin vouches for the address.
            $user = $this->registrar->register($data, null, $admin, verified: true);
        } catch (EmailAlreadyTakenException) {
            $io->error(\sprintf('A user with the email address "%s" already exists.', $data->email));

            return Command::FAILURE;
        }

        $io->success(\sprintf('Created the %s "%s" (%s).', $admin ? 'admin' : 'user', $user->getDisplayName(), $user->getEmail()));

        return Command::SUCCESS;
    }
}
