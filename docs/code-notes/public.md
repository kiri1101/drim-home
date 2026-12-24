# Notes: public

## `public/index.php`

**`if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {`**

Determine if the application is in maintenance mode...

**`require __DIR__.'/../vendor/autoload.php';`**

Register the Composer autoloader...

**`$app = require_once __DIR__.'/../bootstrap/app.php';`**

Bootstrap Laravel and handle the request...
