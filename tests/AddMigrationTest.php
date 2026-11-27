<?php

declare(strict_types=1);

namespace Celema\Quma\Tests;

use Celema\Console\Buffer;
use Celema\Console\Io;
use Celema\Console\Runner;

/**
 * @internal
 */
class AddMigrationTest extends TestCase
{
	/** @var list<string> */
	private array $tempDirs = [];

	public function testAddMigrationPromptsWhenFileNameIsOmitted(): void
	{
		$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'quma-migrations-prompt-' . uniqid();
		mkdir($dir, 0o700, recursive: true);
		$migration = null;

		try {
			$buffer = new Buffer("prompted migration\n");
			$out = new Io($buffer);
			$exit = new Runner($this->commands(migrations: ['temp' => $dir]), $out)->run(['run', 'add-migration']);
			$output = $buffer->output();

			preg_match('/Migration created:\s*(\S+)/', $output, $matches);
			$migration = $matches[1] ?? '';

			$this->assertSame(0, $exit);
			$this->assertStringContainsString('Name of the migration script:', $output);
			$this->assertStringEndsWith('prompted-migration.sql', $migration);
		} finally {
			if (is_string($migration) && is_file($migration)) {
				unlink($migration);
			}

			if (is_dir($dir)) {
				rmdir($dir);
			}
		}
	}

	public function testAddMigrationAbortsWithoutPromptInput(): void
	{
		$buffer = new Buffer();
		$out = new Io($buffer);
		$exit = new Runner($this->commands(migrations: []), $out)->run(['run', 'add-migration']);

		$this->assertSame(1, $exit);
		$this->assertStringContainsString('No input provided. Aborting.', $buffer->output());
	}

	public function testAddMigrationRejectsSurplusArguments(): void
	{
		$buffer = new Buffer();
		$out = new Io($buffer);
		$exit = new Runner($this->commands(migrations: []), $out)->run(['run', 'add-migration', 'test.sql', 'extra']);

		$this->assertSame(2, $exit);
		$this->assertStringContainsString("Unexpected argument 'extra'", $buffer->errorOutput());
	}

	public function testPhpMigrationNameFallsBackForPunctuationOnlyFileName(): void
	{
		// The `--` separator lets the dashed file name pass as a positional.
		$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'quma-migrations-name-' . uniqid();
		mkdir($dir, 0o700, true);
		$migration = null;

		try {
			ob_start();
			$exit = $this->consoleRunner($this->commands(migrations: ['temp' => $dir]))->run([
				'run',
				'add-migration',
				'--',
				'---.php',
			]);
			$output = (string) ob_get_clean();

			// run() now returns an exit code; the created path is printed as
			// "Migration created:\n<path>".
			preg_match('/Migration created:\s*(\S+)/', $output, $matches);
			$migration = $matches[1] ?? '';

			$this->assertSame(0, $exit);
			$this->assertNotSame('', $migration);
			$this->assertStringContainsString(
				'Implement migration Migration before running it.',
				(string) file_get_contents($migration),
			);
		} finally {
			if (is_string($migration) && is_file($migration)) {
				unlink($migration);
			}

			if (is_dir($dir)) {
				rmdir($dir);
			}
		}
	}

	public function testAddMigrationWithoutDirectories(): void
	{
		ob_start();
		$result = $this->consoleRunner($this->commands(migrations: []))->run(['run', 'add-migration', 'test.sql']);
		$output = ob_get_contents();
		ob_end_clean();

		$this->assertSame(1, $result);
		$this->assertSame("No migration directories configured. Aborting.\n", $output);
	}

	public function testAddMigrationWithInvalidDirectory(): void
	{
		ob_start();
		$result = $this->consoleRunner($this->commands(migrations: ['empty' => []]))->run([
			'run',
			'add-migration',
			'test.sql',
		]);
		$output = ob_get_contents();
		ob_end_clean();

		$this->assertSame(1, $result);
		$this->assertSame("No valid migration directory found. Aborting.\n", $output);
	}

	public function testAddMigrationCreatesTimestampedLowercaseSqlFile(): void
	{
		$dir = $this->tempDir();
		[$exit, $output] = $this->add(['Create Users_Table'], ['temp' => $dir]);

		$this->assertSame(0, $exit);
		$files = $this->files($dir);
		$this->assertCount(1, $files);
		$this->assertMatchesRegularExpression('/^\d{6}-\d{6}-create-users-table\.sql$/', $files[0]);
		$this->assertSame('', file_get_contents($dir . '/' . $files[0]));
		$this->assertSame("Migration created:\n" . realpath($dir) . "/{$files[0]}\n", $output);
	}

	public function testAddMigrationCreatesPhpMigrationClass(): void
	{
		$dir = $this->tempDir();
		[$exit] = $this->add(['add_user Roles.PHP'], ['temp' => $dir]);

		$this->assertSame(0, $exit);
		$files = $this->files($dir);
		$this->assertCount(1, $files);
		$this->assertMatchesRegularExpression('/^(\d{6})-(\d{6})-add-user-roles\.php$/', $files[0]);
		$timestamp = str_replace('-', '_', substr($files[0], 0, 13));
		$content = (string) file_get_contents($dir . '/' . $files[0]);
		$this->assertStringContainsString("namespace Quma\\Migrations\\M{$timestamp}_AddUserRoles;", $content);
		$this->assertStringContainsString('Implement migration AddUserRoles before running it.', $content);
	}

	public function testAddMigrationUsesFirstDirectoryOfFirstNamespace(): void
	{
		$first = $this->tempDir();
		$second = $this->tempDir();
		[$exit] = $this->add(['first'], ['temp' => [$first, $second]]);

		$this->assertSame(0, $exit);
		$this->assertCount(1, $this->files($first));
		$this->assertSame([], $this->files($second));
	}

	public function testAddMigrationUsesFirstDirectoryOfTheNamedNamespace(): void
	{
		$app = $this->tempDir();
		$first = $this->tempDir();
		$second = $this->tempDir();
		[$exit] = $this->add(['--namespace=billing', 'invoices'], ['default' => $app, 'billing' => [$first, $second]]);

		$this->assertSame(0, $exit);
		$this->assertSame([], $this->files($app));
		$this->assertCount(1, $this->files($first));
		$this->assertSame([], $this->files($second));
	}

	public function testAddMigrationCallsAFlatListDefault(): void
	{
		$dir = $this->tempDir();
		[$exit] = $this->add(['--namespace=default', 'users'], [$dir]);

		$this->assertSame(0, $exit);
		$this->assertCount(1, $this->files($dir));
	}

	public function testAddMigrationRejectsAnUnknownNamespace(): void
	{
		$dir = $this->tempDir();
		[$namespacedExit, $namespacedOutput] = $this->add(['--namespace=billing', 'invoices'], ['default' => $dir]);
		[$flatExit, $flatOutput] = $this->add(['--namespace=billing', 'invoices'], [$dir]);

		$this->assertSame(1, $namespacedExit);
		$this->assertSame("Migration namespace 'billing' does not exist. Aborting.\n", $namespacedOutput);
		$this->assertSame(1, $flatExit);
		$this->assertSame("Migration namespace 'billing' does not exist. Aborting.\n", $flatOutput);
		$this->assertSame([], $this->files($dir));
	}

	public function testAddMigrationWithoutPromptInputCreatesNoFile(): void
	{
		$dir = $this->tempDir();
		[$exit, $output, $errors] = $this->add([], ['temp' => $dir]);

		$this->assertSame(1, $exit);
		$this->assertStringEndsWith("No input provided. Aborting.\n", $output);
		$this->assertSame('', $errors);
		$this->assertSame([], $this->files($dir));
	}

	public function testAddMigrationRejectsWrongExtension(): void
	{
		$dir = $this->tempDir();
		[$exit, $output, $errors] = $this->add(['notes.txt'], ['temp' => $dir]);

		$this->assertSame(1, $exit);
		$this->assertSame("Wrong file extension 'txt'. Use 'sql', 'php' or 'tpql' instead.\nAborting.\n", $output);
		$this->assertSame('', $errors);
		$this->assertSame([], $this->files($dir));
	}

	public function testAddMigrationRejectsDirectoryInsideVendor(): void
	{
		$dir = $this->tempDir() . '/vendor';
		mkdir($dir);
		[$exit, $output] = $this->add(['vendored'], ['temp' => $dir]);
		$dir = (string) realpath($dir);

		$this->assertSame(1, $exit);
		$this->assertSame("The migrations directory is inside './vendor'.\n  -> {$dir}\nAborting.\n", $output);
		$this->assertSame([], $this->files($dir));
	}

	public function testAddMigrationRejectsReadOnlyDirectory(): void
	{
		$dir = $this->tempDir();
		chmod($dir, 0o500);

		try {
			[$exit, $output] = $this->add(['readonly'], ['temp' => $dir]);
		} finally {
			chmod($dir, 0o700);
		}

		$dir = (string) realpath($dir);
		$this->assertSame(1, $exit);
		$this->assertSame("Migrations directory is not writable\n  -> {$dir}\nAborting. \n", $output);
		$this->assertSame([], $this->files($dir));
	}

	public function testAddMigrationCannotCreateFile(): void
	{
		$tempFile = tempnam(sys_get_temp_dir(), 'quma-migrations-');

		if ($tempFile === false) {
			$this->fail('Unable to create a temporary file for the test.');
		}

		$handler = set_error_handler(static fn(): bool => true);
		try {
			ob_start();
			$result = $this->consoleRunner($this->commands(migrations: ['temp' => $tempFile]))->run([
				'run',
				'add-migration',
				'test.sql',
			]);
			$output = ob_get_contents();
			ob_end_clean();
		} finally {
			if ($handler !== null) {
				restore_error_handler();
			}
		}

		if (is_file($tempFile)) {
			unlink($tempFile);
		}

		$this->assertSame(1, $result);
		$this->assertMatchesRegularExpression(
			'/^Could not create migration file: .+\\nAborting\\.\\n$/',
			(string) $output,
		);
	}

	/**
	 * Runs the add-migration command and returns its exit code, output and error output.
	 *
	 * @param list<string> $args
	 * @param array<array-key, mixed> $migrations
	 * @return array{int, string, string}
	 */
	private function add(array $args, array $migrations, string $input = ''): array
	{
		$buffer = new Buffer($input);
		$io = new Io($buffer);
		$exit = new Runner($this->commands(migrations: $migrations), $io)->run(['run', 'add-migration', ...$args]);

		return [$exit, $buffer->output(), $buffer->errorOutput()];
	}

	/** @return list<string> */
	private function files(string $dir): array
	{
		$files = array_values(array_diff((array) scandir($dir), ['.', '..']));
		sort($files);

		return $files;
	}

	private function tempDir(): string
	{
		$dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'quma-add-' . uniqid();
		mkdir($dir, 0o700);
		$this->tempDirs[] = $dir;

		return $dir;
	}

	protected function tearDown(): void
	{
		foreach (array_reverse($this->tempDirs) as $dir) {
			$this->removeDir($dir);
		}

		$this->tempDirs = [];
		parent::tearDown();
	}

	private function removeDir(string $dir): void
	{
		if (!is_dir($dir)) {
			return;
		}

		foreach ($this->files($dir) as $file) {
			$path = $dir . '/' . $file;
			is_dir($path) ? $this->removeDir($path) : unlink($path);
		}

		rmdir($dir);
	}
}
