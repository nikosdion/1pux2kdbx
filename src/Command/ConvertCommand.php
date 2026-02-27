<?php
/*
 * @package   1pux2kdbx
 * @copyright Copyright (c) 2026 Nicholas K. Dionysopoulos
 * @license   https://www.gnu.org/licenses/gpl-3.0.txt GNU General Public License, version 3 or later
 */

declare(strict_types=1);

namespace Dionysopoulos\PuxToKdbx\Command;

use Dionysopoulos\PuxToKdbx\Converter\Converter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;

#[AsCommand(
	name: 'convert',
	description: 'Convert a 1Password .1pux export to a KeePass .kdbx file',
)]
final class ConvertCommand extends Command
{
	protected function configure(): void
	{
		$this
			->addArgument('input', InputArgument::REQUIRED, 'Path to the .1pux file')
			->addArgument('output', InputArgument::REQUIRED, 'Path for the output .kdbx file')
			->addOption(
				'password', 'p', InputOption::VALUE_REQUIRED, 'Password for the KDBX file (prompted if not given)'
			)
			->addOption('kdf-rounds', null, InputOption::VALUE_REQUIRED, 'KDF transformation rounds', '60000')
			->addOption('max-attachment-size', null, InputOption::VALUE_REQUIRED, 'Maximum attachment size in MB', '10')
			->addOption('database-name', null, InputOption::VALUE_REQUIRED, 'Database name (defaults to account name)');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$inputPath  = $input->getArgument('input');
		$outputPath = $input->getArgument('output');

		if (!file_exists($inputPath))
		{
			$output->writeln(sprintf('<error>Input file not found: %s</error>', $inputPath));

			return Command::FAILURE;
		}

		$password = $input->getOption('password');

		if ($password === null)
		{
			$helper   = $this->getHelper('question');
			$question = new Question('Enter KDBX password: ');
			$question->setHidden(true);
			$question->setHiddenFallback(false);
			$password = $helper->ask($input, $output, $question);

			if ($password === null || $password === '')
			{
				$output->writeln('<error>Password cannot be empty.</error>');

				return Command::FAILURE;
			}

			$confirm = new Question('Confirm password: ');
			$confirm->setHidden(true);
			$confirm->setHiddenFallback(false);
			$confirmed = $helper->ask($input, $output, $confirm);

			if ($password !== $confirmed)
			{
				$output->writeln('<error>Passwords do not match.</error>');

				return Command::FAILURE;
			}
		}

		$kdfRounds         = (int) $input->getOption('kdf-rounds');
		$maxAttachmentSize = (int) $input->getOption('max-attachment-size');
		$databaseName      = $input->getOption('database-name');

		$output->writeln(sprintf('Converting <info>%s</info> → <info>%s</info>', $inputPath, $outputPath));

		try
		{
			$converter = new Converter(
				$inputPath, $outputPath, $password, [
				'kdfRounds'           => $kdfRounds,
				'maxAttachmentSizeMb' => $maxAttachmentSize,
				'databaseName'        => $databaseName,
			]
			);

			$summary = $converter->convert();
		}
		catch (\Throwable $e)
		{
			$output->writeln(sprintf('<error>Conversion failed: %s</error>', $e->getMessage()));

			if ($output->isVerbose())
			{
				$output->writeln($e->getTraceAsString());
			}

			return Command::FAILURE;
		}

		$output->writeln('');
		$output->writeln('<info>Conversion complete!</info>');
		$output->writeln(sprintf('  Items converted:      %d', $summary['items']));
		$output->writeln(sprintf('  Attachments processed: %d', $summary['attachments']));

		if (!empty($summary['warnings']))
		{
			$output->writeln('');
			$output->writeln(sprintf('<comment>Warnings (%d):</comment>', count($summary['warnings'])));

			foreach ($summary['warnings'] as $warning)
			{
				$output->writeln(sprintf('  - %s', $warning));
			}
		}

		return Command::SUCCESS;
	}
}
