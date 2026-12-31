<?php

namespace Tests\Unit;

use CodeHqDk\MyDashboard\WidgetGenerator\Command\GenerateWidgetCommand;
use CodeHqDk\MyDashboard\Interfaces\WidgetTypeFormHelperInterface;
use CodeHqDk\MyDashboard\Interfaces\WidgetTypeSettings;
use CodeHqDk\MyDashboard\Interfaces\WidgetTypeViewHelperInterface;
use Codeception\Stub;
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
        $I->assertFileExists($this->projectDir . '/runtime/.gitkeep');
        $I->assertFileExists($this->projectDir . '/.gitignore');
        $I->assertStringContainsString('/runtime/', (string) file_get_contents($this->projectDir . '/.gitignore'));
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
            $composerJson['autoload']['psr-4']['CodeHqDk\\MyDashboard\\Widget\\HelloWorldWidget\\']
        );
        $I->assertArrayNotHasKey(
            'CodeHqDk\\MyDashboard\\Widget\\HelloWorldWidget',
            $composerJson['autoload']['psr-4']
        );
    }

    public function fixesAnExistingNamespaceWithoutTrailingSeparator(UnitTester $I): void
    {
        // Arrange: simulate the incorrect PSR-4 mapping written by the old generator.
        $composerPath = $this->projectDir . '/composer.json';
        $composerJson = json_decode((string) file_get_contents($composerPath), true, 512, JSON_THROW_ON_ERROR);
        $namespace = 'CodeHqDk\\MyDashboard\\Widget\\IntervalsicuWidget';
        $composerJson['autoload']['psr-4'] = [
            $namespace . '\\' => 'src/',
            $namespace => 'src/',
        ];
        file_put_contents($composerPath, json_encode($composerJson, JSON_THROW_ON_ERROR));

        // Act
        $commandTester = $this->executeCommand('IntervalsIcu');

        // Assert
        $I->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $updatedComposerJson = json_decode((string) file_get_contents($composerPath), true, 512, JSON_THROW_ON_ERROR);
        $autoload = $updatedComposerJson['autoload']['psr-4'];
        $I->assertSame([$namespace . '\\'], array_keys($autoload));
        $I->assertSame('src/', $autoload[$namespace . '\\']);
    }

    public function savesAndRendersTheTextField(UnitTester $I): void
    {
        // Arrange
        $commandTester = $this->executeCommand('Hello World');
        $I->assertSame(Command::SUCCESS, $commandTester->getStatusCode());

        $widgetNamespace = 'CodeHqDk\\MyDashboard\\Widget\\HelloWorldWidget';
        $loader = require dirname(__DIR__, 2) . '/vendor/autoload.php';
        $loader->addPsr4($widgetNamespace . '\\', $this->projectDir . '/src');

        $settingsClass = $widgetNamespace . '\\HelloWorldSettings';
        $settings = $settingsClass::fromArray(['message' => '<b>Saved & shown</b>']);

        // Act
        $viewHelper = Stub::makeEmpty(WidgetTypeViewHelperInterface::class, ['getSettings' => $settings]);
        $viewClass = $widgetNamespace . '\\View\\HelloWorldWidgetView';
        $view = new $viewClass();
        $view->setHelper($viewHelper);
        ob_start();
        include $this->projectDir . '/src/View/HelloWorldWidgetView.tpl.php';
        $widgetHtml = ob_get_clean();

        $formHelper = Stub::makeEmpty(
            WidgetTypeFormHelperInterface::class,
            [
                'getTypeSpecificSettings' => $settings,
                'getWidgetTypeIconUrl' => 'widget-icon.svg',
            ]
        );
        $formClass = $widgetNamespace . '\\Form\\HelloWorldWidgetFormView';
        $form = new $formClass($formHelper);
        $view = $form;
        ob_start();
        include $this->projectDir . '/src/Form/HelloWorldWidgetFormView.tpl.php';
        $formHtml = ob_get_clean();

        // Assert
        $I->assertSame(['message' => '<b>Saved & shown</b>'], $settings->jsonSerialize());
        $I->assertSame('<b>Saved & shown</b>', $settings->getSetupHelperText());
        $I->assertStringContainsString('name="message"', (string) $formHtml);
        $I->assertStringContainsString('value="&lt;b&gt;Saved &amp; shown&lt;/b&gt;"', (string) $formHtml);
        $I->assertStringContainsString('src="widget-icon.svg"', (string) $formHtml);
        $I->assertStringContainsString('Indstilling af Hello World-widget', (string) $formHtml);
        $I->assertStringContainsString('&lt;b&gt;Saved &amp; shown&lt;/b&gt;', (string) $widgetHtml);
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
        file_put_contents($this->projectDir . '/.gitignore', '/custom-cache/');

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
        $gitignore = (string) file_get_contents($this->projectDir . '/.gitignore');
        $I->assertStringContainsString('/custom-cache/', $gitignore);
        $I->assertStringContainsString('/runtime/', $gitignore);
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
