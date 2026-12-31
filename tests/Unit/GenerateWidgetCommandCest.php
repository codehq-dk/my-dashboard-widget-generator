<?php

namespace Tests\Unit;

use CodeHqDk\MyDashboard\WidgetGenerator\Command\GenerateWidgetCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Tests\Support\UnitTester;

class GenerateWidgetCommandCest
{
    private string $projectDir;

    public function _before(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/widget-generator-' . bin2hex(random_bytes(6));
        mkdir($this->projectDir, 0777, true);

        file_put_contents($this->projectDir . '/composer.json', json_encode([
            'name' => 'example/hello-widget',
            'require' => [],
            'autoload' => ['psr-4' => []],
        ], JSON_THROW_ON_ERROR));
    }

    public function _after(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function generatesWidgetFilesWhenNameIsEntered(UnitTester $I): void
    {
        // Arrange: _before() creates an isolated Composer project.
        // Act
        $commandTester = $this->executeCommandWithPrompt('Hello World');
        $exitCode = $commandTester->getStatusCode();

        // Assert
        $I->assertSame(Command::SUCCESS, $exitCode);
        $I->assertFileExists($this->projectDir . '/src/HelloWorldWidgetType.php');
        $I->assertFileExists($this->projectDir . '/src/HelloWorldWidgetProvider.php');
        $I->assertFileExists($this->projectDir . '/src/View/HelloWorldWidgetView.php');
        $I->assertFileExists($this->projectDir . '/src/Form/HelloWorldWidgetFormView.php');
        $I->assertFileExists($this->projectDir . '/public/index.php');
        $I->assertFileExists($this->projectDir . '/public/logo-type2.png');
        $I->assertFileExists($this->projectDir . '/public/logo-type2.LICENSE');
        $I->assertFileExists($this->projectDir . '/public/assets/widgets/hello-world/icon/hello-world.svg');

        $viteConfig = file_get_contents($this->projectDir . '/vite.config.mjs');
        $I->assertStringContainsString(
            "'hello-world-widget': resolve(__dirname, 'typescript/Widgets/HelloWorldWidget.ts')",
            (string) $viteConfig
        );

        $logo = file_get_contents($this->projectDir . '/public/logo-type2.png');
        $I->assertSame("\x89PNG\r\n\x1a\n", substr((string) $logo, 0, 8));
        $I->assertStringContainsString('HelloWorldWidgetProvider::class', (string) file_get_contents($this->projectDir . '/public/index.php'));

        $composerJson = json_decode(
            (string) file_get_contents($this->projectDir . '/composer.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $I->assertSame('^4.0', $composerJson['require']['codehq-dk/my-dashboard-interfaces']);
        $I->assertSame('^1.0', $composerJson['require-dev']['codehq-dk/my-dashboard-widget-tester']);
        $I->assertSame(
            'src/',
            $composerJson['autoload']['psr-4']['CodeHqDk\\MyDashboard\\Widget\\HelloWorldWidget']
        );
    }

    public function doesNotOverwriteAnExistingFile(UnitTester $I): void
    {
        // Arrange: create a file that the generator must leave unchanged.
        $existingPackageJson = '{"name":"keep-this-file"}';
        file_put_contents($this->projectDir . '/package.json', $existingPackageJson);
        $originalComposerJson = file_get_contents($this->projectDir . '/composer.json');

        // Act
        $commandTester = $this->executeCommand('Another Widget', 'no');

        // Assert
        $I->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $I->assertStringContainsString('Overwrite these files?', $commandTester->getDisplay());
        $I->assertStringContainsString('Generation cancelled. No files were changed.', $commandTester->getDisplay());
        $I->assertSame($existingPackageJson, file_get_contents($this->projectDir . '/package.json'));
        $I->assertSame($originalComposerJson, file_get_contents($this->projectDir . '/composer.json'));
        $I->assertFalse(file_exists($this->projectDir . '/src/AnotherWidgetWidgetType.php'));
    }

    public function overwritesExistingFilesAfterConfirmation(UnitTester $I): void
    {
        // Arrange: put old content at a path that the generator creates.
        mkdir($this->projectDir . '/src', 0777, true);
        file_put_contents($this->projectDir . '/src/HelloWorldWidgetType.php', 'old widget type');

        // Act
        $commandTester = $this->executeCommand('Hello World', 'yes');

        // Assert
        $I->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $I->assertStringContainsString('Overwrite these files?', $commandTester->getDisplay());
        $I->assertStringContainsString(
            "class HelloWorldWidgetType implements WidgetType",
            (string) file_get_contents($this->projectDir . '/src/HelloWorldWidgetType.php')
        );
        $I->assertStringNotContainsString(
            'old widget type',
            (string) file_get_contents($this->projectDir . '/src/HelloWorldWidgetType.php')
        );
    }

    private function executeCommandWithPrompt(string $name): CommandTester
    {
        $commandTester = new CommandTester(new GenerateWidgetCommand());
        $commandTester->setInputs([$name]);
        $this->runInProjectDirectory(fn () => $commandTester->execute([], ['interactive' => true]));

        return $commandTester;
    }

    private function executeCommand(string $name, ?string $confirmation = null): CommandTester
    {
        $commandTester = new CommandTester(new GenerateWidgetCommand());
        if ($confirmation !== null) {
            $commandTester->setInputs([$confirmation]);
        }
        $this->runInProjectDirectory(
            fn () => $commandTester->execute(['name' => $name], ['interactive' => true])
        );

        return $commandTester;
    }

    private function runInProjectDirectory(callable $run): void
    {
        $originalDirectory = getcwd();
        chdir($this->projectDir);

        try {
            $run();
        } finally {
            chdir($originalDirectory);
        }
    }
}
