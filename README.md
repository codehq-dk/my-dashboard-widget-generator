# MyDashboard Widget Generator

Generate a complete, minimal MyDashboard widget scaffold from a Composer project.

![Illustration](illustration.png)

## Usage

Initialize the widget package with Composer, then install this generator as a development dependency:

```bash
composer init
composer require --dev codehq-dk/my-dashboard-widget-generator
```

Run the command from the package root and enter a widget name when prompted (or pass the name directly):

```bash
vendor/bin/generate-widget
vendor/bin/generate-widget "Hello World"
```

The command creates the PHP provider, widget type, settings, view and form classes, PHP templates, a `runtime/` directory for WidgetTester settings, a `.gitignore` that excludes runtime data, the WidgetTester `public/index.php`, the `logo-type2.png` logo, an SVG icon, and Vite/Sass/TypeScript source files. The settings form includes the widget icon and a text input whose value is saved and rendered. It also adds the widget namespace, `my-dashboard-interfaces` requirement, and WidgetTester development requirement to the package's `composer.json`. If generated files already exist, the command lists them and asks before overwriting; declining leaves the project unchanged.

Refresh the Composer lockfile/autoloader and build the frontend assets:

```bash
composer update codehq-dk/my-dashboard-interfaces codehq-dk/my-dashboard-widget-tester
npm install
npm run build
```

The compiled assets are written to `public/assets`, ready to be served by the dashboard. The generated `public/index.php` starts the WidgetTester for local development; run it with `php -S 127.0.0.1:8000 -t public`. The generated view and form templates contain simple Hello World placeholders for you to replace.

## Tests

Run the Codeception unit tests with:

```bash
vendor/bin/codecept run Unit
```
