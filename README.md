# MyDashboard Widget Generator

Generate a complete, minimal MyDashboard widget scaffold from a Composer project.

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

The command creates the PHP provider, widget type, settings, view and form classes, PHP templates, an SVG icon, and Vite/Sass/TypeScript source files. It also adds the widget namespace and `my-dashboard-interfaces` requirement to the package's `composer.json`. Existing generated file paths are never overwritten.

Refresh the Composer lockfile/autoloader and build the frontend assets:

```bash
composer update codehq-dk/my-dashboard-interfaces
npm install
npm run build
```

The compiled assets are written to `public/assets`, ready to be served by the dashboard. The generated view and form templates contain simple Hello World placeholders for you to replace.

## Tests

Run the Codeception unit tests with:

```bash
vendor/bin/codecept run Unit
```
