<?php

declare(strict_types=1);

namespace Tinywan\Mcp\Command;

use Closure;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;
use Tinywan\Mcp\Security\Hs256JwtSigner;

#[AsCommand('mcp:token', 'Issue a short-lived HS256 JWT Bearer token using a secret from an environment variable')]
final class McpTokenCommand extends Command
{
    /** @var Closure(string): string */
    private readonly Closure $envReader;

    /** @var null|Closure(): int */
    private readonly ?Closure $clock;

    /**
     * @param null|Closure(string): string $envReader
     * @param null|Closure(): int $clock
     */
    public function __construct(?Closure $envReader = null, ?Closure $clock = null)
    {
        $this->envReader = $envReader ?? static function (string $name): string {
            $value = getenv($name);

            return is_string($value) ? $value : '';
        };
        $this->clock = $clock;
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('sub', null, InputOption::VALUE_REQUIRED, 'Token subject (Principal ID)')
            ->addOption(
                'secret-env',
                null,
                InputOption::VALUE_REQUIRED,
                'Environment variable holding the HS256 secret',
                'MCP_JWT_SECRET',
            )
            ->addOption('aud', null, InputOption::VALUE_REQUIRED, 'Optional audience claim (e.g. mcp:design)')
            ->addOption('iss', null, InputOption::VALUE_REQUIRED, 'Optional issuer claim')
            ->addOption('ttl', null, InputOption::VALUE_REQUIRED, 'Token lifetime in seconds', '3600')
            ->addOption('scope', null, InputOption::VALUE_REQUIRED, 'Optional space-separated scopes');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $subject = $this->stringOption($input, 'sub');
        $secretEnv = $this->stringOption($input, 'secret-env');
        $ttlRaw = $this->stringOption($input, 'ttl');
        if ($subject === '' || $secretEnv === '' || preg_match('/\A[1-9][0-9]*\z/D', $ttlRaw) !== 1) {
            $io->error('Provide a non-empty --sub, --secret-env, and positive integer --ttl.');

            return self::FAILURE;
        }

        $secret = ($this->envReader)($secretEnv);
        if ($secret === '') {
            $io->error("Environment variable '{$secretEnv}' is empty or not set.");

            return self::FAILURE;
        }

        $audience = $this->optionalStringOption($input, 'aud');
        $issuer = $this->optionalStringOption($input, 'iss');
        $scope = $this->optionalStringOption($input, 'scope');
        $claims = $scope !== null ? ['scope' => $scope] : [];

        try {
            $signer = new Hs256JwtSigner($secret, $issuer, $this->clock);
            $token = $signer->issue($subject, (int) $ttlRaw, $audience, $claims);
        } catch (Throwable $exception) {
            $io->error($exception->getMessage());

            return self::FAILURE;
        }

        $output->writeln($token);

        return self::SUCCESS;
    }

    private function stringOption(InputInterface $input, string $name): string
    {
        return self::trimString($input->getOption($name));
    }

    private static function trimString(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function optionalStringOption(InputInterface $input, string $name): ?string
    {
        $value = $this->stringOption($input, $name);

        return $value === '' ? null : $value;
    }
}
