<?php

namespace CodeHqDk\MyDashboard\WidgetGenerator\Command;

use JsonException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\String\UnicodeString;

#[AsCommand(
    name: 'my-dashboard:widget:generate',
    description: 'Generate a ready-to-customize MyDashboard widget'
)]
class GenerateWidgetCommand extends Command
{
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::OPTIONAL, 'Widget name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $name = trim((string) ($input->getArgument('name') ?? $io->ask('Widget name')));

        if ($name === '') {
            $io->error('A widget name is required.');

            return Command::FAILURE;
        }

        $asciiName = strtolower((new UnicodeString($name))->ascii()->toString());
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $asciiName), '-');
        $className = str_replace(' ', '', ucwords(str_replace('-', ' ', $slug)));

        if ($slug === '' || !preg_match('/^[a-z][a-z0-9-]*$/', $slug)) {
            $io->error('The widget name must contain at least one letter or number and start with a letter.');

            return Command::FAILURE;
        }

        $projectDir = getcwd();
        $composerPath = $projectDir . '/composer.json';
        if (!is_file($composerPath)) {
            $io->error('Run this command from the root of a Composer project created with composer init.');

            return Command::FAILURE;
        }

        try {
            $composerJson = json_decode((string) file_get_contents($composerPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $io->error('The project composer.json is not valid JSON.');

            return Command::FAILURE;
        }

        if (
            !is_array($composerJson)
            || !is_array($composerJson['require'] ?? [])
            || !is_array($composerJson['require-dev'] ?? [])
            || !is_array($composerJson['autoload'] ?? [])
            || !is_array($composerJson['autoload']['psr-4'] ?? [])
        ) {
            $io->error('The project composer.json must contain valid require, require-dev, and autoload.psr-4 objects.');

            return Command::FAILURE;
        }

        $packageName = $composerJson['name'] ?? null;
        if (!is_string($packageName) || !preg_match('#^[a-z0-9_.-]+/[a-z0-9_.-]+$#i', $packageName)) {
            $io->error('The project composer.json must contain a valid vendor/package name.');

            return Command::FAILURE;
        }

        $namespace = 'CodeHqDk\\MyDashboard\\Widget\\' . $className . 'Widget';
        $namespacePrefix = $namespace . '\\';
        $resourceDir = dirname(__DIR__, 2) . '/resources';
        $logoPath = $resourceDir . '/logo-type2.png';
        $logoLicensePath = $resourceDir . '/logo-type2.LICENSE';
        if (!is_readable($logoPath) || !is_readable($logoLicensePath)) {
            $io->error('The bundled widget logo or its license file is missing or unreadable.');

            return Command::FAILURE;
        }

        $logo = file_get_contents($logoPath);
        $logoLicense = file_get_contents($logoLicensePath);
        if ($logo === false || $logoLicense === false) {
            $io->error('The bundled widget logo or its license file could not be read.');

            return Command::FAILURE;
        }

        $files = $this->getFiles($namespace, $className, $slug, $name, $packageName, $logo, $logoLicense);

        $existingFiles = [];
        foreach (array_keys($files) as $relativePath) {
            if (file_exists($projectDir . '/' . $relativePath)) {
                $existingFiles[] = $relativePath;
            }
        }

        if ($existingFiles !== []) {
            $io->warning('The following generated files already exist:');
            $io->listing($existingFiles);

            if (!$input->isInteractive()) {
                $io->error('Run the command interactively to confirm overwriting these files.');

                return Command::FAILURE;
            }

            if (!$io->confirm('Overwrite these files?', false)) {
                $io->warning('Generation cancelled. No files were changed.');

                return Command::SUCCESS;
            }
        }

        $autoload = $composerJson['autoload']['psr-4'] ?? [];
        foreach ([$namespace, $namespacePrefix] as $autoloadPrefix) {
            if (isset($autoload[$autoloadPrefix]) && $autoload[$autoloadPrefix] !== 'src/') {
                $io->error(sprintf('Composer already maps %s to a different directory.', $autoloadPrefix));

                return Command::FAILURE;
            }
        }

        $composerJson['require'] ??= [];
        $composerJson['require']['codehq-dk/my-dashboard-interfaces'] ??= '^4.0';
        $composerJson['require-dev'] ??= [];
        $composerJson['require-dev']['codehq-dk/my-dashboard-widget-tester'] ??= '^1.0';
        $composerJson['autoload']['psr-4'] ??= [];
        unset($composerJson['autoload']['psr-4'][$namespace]);
        $composerJson['autoload']['psr-4'][$namespacePrefix] = 'src/';

        $gitignorePath = $projectDir . '/.gitignore';
        if (is_file($gitignorePath)) {
            if (!is_readable($gitignorePath)) {
                $io->error('The existing .gitignore file is not readable.');

                return Command::FAILURE;
            }

            $existingGitignore = file_get_contents($gitignorePath);
            if ($existingGitignore === false) {
                $io->error('The existing .gitignore file could not be read.');

                return Command::FAILURE;
            }

            $files['.gitignore'] = $this->mergeGitignore($existingGitignore, $files['.gitignore']);
        }

        $filesystem = new Filesystem();
        foreach ($files as $relativePath => $contents) {
            $filesystem->dumpFile($projectDir . '/' . $relativePath, $contents);
        }
        $filesystem->dumpFile(
            $composerPath,
            json_encode($composerJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL
        );

        $io->success(sprintf('Generated the %s widget in %s.', $name, $projectDir));
        $io->listing([
            'Run composer update codehq-dk/my-dashboard-interfaces codehq-dk/my-dashboard-widget-tester.',
            'Run npm install && npm run build to compile the widget assets.',
        ]);

        return Command::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    private function getFiles(
        string $namespace,
        string $className,
        string $slug,
        string $name,
        string $packageName,
        string $logo,
        string $logoLicense
    ): array {
        [$packageVendor, $package] = explode('/', $packageName, 2);
        $baseName = $className . 'Widget';
        $settingsClass = $className . 'Settings';
        $providerClass = $className . 'WidgetProvider';
        $viewClass = $className . 'WidgetView';
        $formClass = $className . 'WidgetFormView';
        $phpName = var_export($name, true);
        $htmlName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $phpSlug = var_export($slug, true);
        $phpPackageVendor = var_export($packageVendor, true);
        $phpPackage = var_export($package, true);

        return [
            '.gitignore' => "/vendor/\n/node_modules/\n/runtime/\n",
            "src/{$baseName}Type.php" => <<<PHP
                <?php

                namespace {$namespace};

                use CodeHqDk\\MyDashboard\\Interfaces\\WidgetType;

                class {$baseName}Type implements WidgetType
                {
                    public static function getTypeId(): string
                    {
                        return {$phpSlug};
                    }

                    public function getName(): string
                    {
                        return {$phpName};
                    }

                    public function getDescription(): string
                    {
                        return 'A simple Hello World widget.';
                    }

                    public function getPromotionHtml(): string
                    {
                        return 'Hello World!';
                    }

                    public function getIcon(): string
                    {
                        return '{$slug}.svg';
                    }

                    public function requireAuth(): bool
                    {
                        return false;
                    }
                }
                PHP . "\n",
            "src/{$settingsClass}.php" => <<<PHP
                <?php

                namespace {$namespace};

                use CodeHqDk\\MyDashboard\\Interfaces\\WidgetTypeSettings;

                class {$settingsClass} implements WidgetTypeSettings
                {
                    private string \$message = '';

                    public function getMessage(): string
                    {
                        return \$this->message;
                    }

                    public function setMessage(string \$message): void
                    {
                        \$this->message = \$message;
                    }

                    public function jsonSerialize(): array
                    {
                        return [
                            'message' => \$this->message,
                        ];
                    }

                    public static function fromArray(array \$data): self
                    {
                        \$settings = new self();
                        \$settings->setMessage((string) (\$data['message'] ?? ''));

                        return \$settings;
                    }

                    public function getSetupHelperText(): string
                    {
                        return \$this->message !== '' ? \$this->message : 'Hello World!';
                    }
                }
                PHP . "\n",
            "src/{$providerClass}.php" => <<<PHP
                <?php

                namespace {$namespace};

                use CodeHqDk\\MyDashboard\\Interfaces\\WidgetProvider;
                use {$namespace}\\Form\\{$formClass};
                use {$namespace}\\View\\{$viewClass};

                class {$providerClass} implements WidgetProvider
                {
                    public function returnComposerPackageVendorName(): string
                    {
                        return {$phpPackageVendor};
                    }

                    public function returnComposerPackageName(): string
                    {
                        return {$phpPackage};
                    }

                    public function returnWidgetType(): string
                    {
                        return {$baseName}Type::class;
                    }

                    public function returnWidgetView(): string
                    {
                        return {$viewClass}::class;
                    }

                    public function returnWidgetSettings(): string
                    {
                        return {$settingsClass}::class;
                    }

                    public function returnWidgetFormView(): string
                    {
                        return {$formClass}::class;
                    }
                }
                PHP . "\n",
            "src/View/{$viewClass}.php" => <<<PHP
                <?php

                namespace {$namespace}\\View;

                use CodeHqDk\\MyDashboard\\Interfaces\\WidgetTypeBaseView;
                use CodeHqDk\\MyDashboard\\Interfaces\\WidgetTypeSettings;
                use CodeHqDk\\MyDashboard\\Interfaces\\WidgetTypeView;
                use {$namespace}\\{$settingsClass};

                class {$viewClass} extends WidgetTypeBaseView implements WidgetTypeView
                {
                    public function getSettings(): ?WidgetTypeSettings
                    {
                        return \$this->getHelper()->getSettings({$settingsClass}::class);
                    }

                    public function getMessage(): string
                    {
                        \$settings = \$this->getSettings();

                        return \$settings instanceof {$settingsClass} ? \$settings->getMessage() : '';
                    }
                }
                PHP . "\n",
            "src/View/{$viewClass}.tpl.php" => <<<PHP
                <?php

                use {$namespace}\\View\\{$viewClass};

                /** @var {$viewClass} \$view */
                ?>
                <div class="widget-type-{$slug}">
                    <div class="widget-body"><?= htmlspecialchars(\$view->getMessage() !== '' ? \$view->getMessage() : 'Hello World!', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>
                </div>
                PHP . "\n",
            "src/Form/{$formClass}.php" => <<<PHP
                <?php

                namespace {$namespace}\\Form;

                use CodeHqDk\\MyDashboard\\Interfaces\\WidgetTypeFormHelperInterface;
                use CodeHqDk\\MyDashboard\\Interfaces\\WidgetTypeFormView;
                use {$namespace}\\{$settingsClass};

                class {$formClass} implements WidgetTypeFormView
                {
                    public function __construct(private WidgetTypeFormHelperInterface \$helper)
                    {
                    }

                    public function getHelper(): WidgetTypeFormHelperInterface
                    {
                        return \$this->helper;
                    }

                    public function getSettings(): ?{$settingsClass}
                    {
                        \$settings = \$this->helper->getTypeSpecificSettings();

                        return \$settings instanceof {$settingsClass} ? \$settings : null;
                    }
                }
                PHP . "\n",
            "src/Form/{$formClass}.tpl.php" => <<<PHP
                <?php

                use {$namespace}\\Form\\{$formClass};
                use {$namespace}\\{$baseName}Type;

                /** @var {$formClass} \$view */
                ?>
                <!DOCTYPE html>
                <html lang="en">
                <head>
                    <?= \$view->getHelper()->getSetupPageHead() ?>
                </head>
                <body>
                <?= \$view->getHelper()->getDesignHeader() ?>
                <main class="container p-2">
                    <div class="is-flex is-align-items-center my-3">
                        <img class="image is-64x64 mr-2" src="<?= \$view->getHelper()->getWidgetTypeIconUrl(new {$baseName}Type()) ?>" alt="">
                        <h4 class="title is-4">Indstilling af {$htmlName}-widget</h4>
                    </div>
                    <form action="<?= \$view->getHelper()->getWidgetFormPostUrl() ?>" method="post">
                        <?= \$view->getHelper()->insertCommonHiddenFormElements() ?>
                        <?= \$view->getHelper()->insertPredefinedSettingsDropdown() ?>
                        <div class="field">
                            <label class="label" for="message">Message</label>
                            <div class="control">
                                <input class="input" id="message" name="message" type="text" value="<?= htmlspecialchars(\$view->getSettings()?->getMessage() ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" placeholder="Hello World!">
                            </div>
                        </div>
                        <?= \$view->getHelper()->insertCommonSettingsFormElements() ?>
                        <button class="button is-primary" type="submit" name="save_widget_settings">Save</button>
                    </form>
                </main>
                </body>
                </html>
                PHP . "\n",
            "sass/Widgets/{$slug}.scss" => <<<SCSS
                .widget-type-{$slug} {
                    width: 100%;
                    height: 100%;

                    .widget-body {
                        padding: 1rem;
                    }
                }
                SCSS . "\n",
            "typescript/Widgets/{$baseName}.ts" => <<<TS
                import '../../sass/Widgets/{$slug}.scss';

                console.log('Hello World!');
                TS . "\n",
            'typescript/tsconfig.json' => <<<'JSON'
                {
                    "compilerOptions": {
                        "target": "ES2022",
                        "module": "ESNext",
                        "moduleResolution": "bundler",
                        "baseUrl": ".",
                        "paths": {
                            "typescript/*": ["*"]
                        },
                        "strict": true,
                        "noImplicitThis": true,
                        "esModuleInterop": true,
                        "forceConsistentCasingInFileNames": true,
                        "skipLibCheck": true,
                        "sourceMap": true,
                        "types": []
                    },
                    "include": ["**/*.ts", "**/*.d.ts"],
                    "exclude": ["node_modules"]
                }
                JSON . "\n",
            'typescript/vite-env.d.ts' => "/// <reference types=\"vite/client\" />\n\ndeclare module '*.scss';\n",
            'vite.config.mjs' => <<<JS
                import { defineConfig } from 'vite';
                import { resolve, dirname } from 'path';
                import { fileURLToPath } from 'url';

                const __dirname = dirname(fileURLToPath(import.meta.url));

                export default defineConfig({
                    root: '.',
                    publicDir: false,
                    resolve: {
                        alias: {
                            typescript: resolve(__dirname, 'typescript'),
                        },
                    },
                    build: {
                        outDir: 'public/assets',
                        emptyOutDir: false,
                        manifest: 'manifest.json',
                        sourcemap: false,
                        rollupOptions: {
                            input: {
                                '{$slug}-widget': resolve(__dirname, 'typescript/Widgets/{$baseName}.ts'),
                            },
                            output: {
                                entryFileNames: 'widgets/{$slug}/js/[name].[hash].js',
                                chunkFileNames: 'widgets/{$slug}/js/chunks/[name].[hash].js',
                                assetFileNames: 'widgets/{$slug}/css/[name].[hash][extname]',
                            },
                        },
                    },
                });
                JS . "\n",
            'package.json' => json_encode([
                'name' => $slug . '-widget-assets',
                'private' => true,
                'scripts' => [
                    'build' => 'vite build',
                    'watch' => 'vite build --watch',
                    'dev' => 'vite',
                    'typecheck' => 'tsc --noEmit -p typescript/tsconfig.json',
                ],
                'devDependencies' => [
                    'sass' => '^1.109.0',
                    'typescript' => '^5.8.3',
                    'vite' => '^6.4.1',
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
            'public/index.php' => <<<PHP
                <?php

                use CodeHqDk\\MyDashboard\\WidgetTester\\ProjectPaths;
                use CodeHqDk\\MyDashboard\\WidgetTester\\WidgetTester;
                use {$namespace}\\{$providerClass};

                require dirname(__DIR__) . '/vendor/autoload.php';

                \$projectPaths = new ProjectPaths(dirname(__DIR__));
                \$widgetTester = new WidgetTester({$providerClass}::class, \$projectPaths);
                \$widgetTester->start();
                PHP . "\n",
            'public/logo-type2.png' => $logo,
            'public/logo-type2.LICENSE' => $logoLicense,
            'runtime/.gitkeep' => '',
            "public/assets/widgets/{$slug}/icon/{$slug}.svg" => <<<SVG
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" role="img" aria-label="Widget">
                    <rect x="4" y="8" width="56" height="44" rx="4" fill="#2f6b45"/>
                    <path d="M12 56h40M20 52v4m24-4v4" fill="none" stroke="#5b3b24" stroke-linecap="round" stroke-width="4"/>
                    <text x="32" y="36" fill="#fff" font-family="sans-serif" font-size="12" text-anchor="middle">Hi!</text>
                </svg>
                SVG . "\n",
        ];
    }

    private function mergeGitignore(string $existing, string $generated): string
    {
        $existing = str_replace(["\r\n", "\r"], "\n", $existing);
        $lines = $existing === '' ? [] : explode("\n", rtrim($existing, "\n"));
        $requiredLines = explode("\n", trim($generated));

        foreach ($requiredLines as $line) {
            if (!in_array($line, $lines, true)) {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines) . "\n";
    }
}
