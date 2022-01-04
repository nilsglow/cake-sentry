<?php


/**
 * Description of SentryErrorHandler
 *
 * @author Sandreu
 */
class SentryErrorHandler extends ErrorHandler {

    private static $initialized = false;

    protected static function sentryLog($exception) {
        if (Configure::read('debug')==0 || !Configure::read('Sentry.production_only')) {

            if (!static::$initialized) {
                \Sentry\init(Configure::read('Sentry.PHP.server'));

                // if (Configure::read('Sentry.deferred_sending')) {
                    // static::$client->store_errors_for_bulk_send = true;
                    // register_shutdown_function([static::$client, 'sendUnsentErrors']);
                // }

				static::$initialized = true;
            }

            \Sentry\captureException($exception);
        }
    }

    public static function handleException($exception) {
        try {
            // Avoid bot scan errors
            if (Configure::read('Sentry.avoid_bot_scan_errors') && ($exception instanceof MissingControllerException || $exception instanceof MissingPluginException) && Configure::read('debug')==0) {
                echo Configure::read('Sentry.avoid_bot_scan_errors');
                exit(0);
            }

            self::sentryLog($exception);

            return parent::handleException($exception);
        } catch (Exception $e) {
            return parent::handleException($e);
        }
    }

    public static function handleError($code, $description, $file = null, $line = null, $context = null) {
		if (error_reporting() === 0) {
			// no error_reporting, so we do not capture this one...
			return false;
		}

        try {
            $e = new ErrorException($description, 0, $code, $file, $line);
            self::sentryLog($e);

            return parent::handleError($code, $description, $file, $line, $context);
        } catch (Exception $e) {
            self::handleException($e);
        }
    }
}
