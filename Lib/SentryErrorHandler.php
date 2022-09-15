<?php


/**
 * Description of SentryErrorHandler
 *
 * @author Sandreu
 */
class SentryErrorHandler extends ErrorHandler {

    protected static function sentryLog($exception) {
        if (Configure::read('debug')==0 || !Configure::read('Sentry.production_only')) {

            if (!Configure::read('Sentry.initialized')) {
                \Sentry\init(Configure::read('Sentry.PHP.server'));

                // if (Configure::read('Sentry.deferred_sending')) {
                    // static::$client->store_errors_for_bulk_send = true;
                    // register_shutdown_function([static::$client, 'sendUnsentErrors']);
                // }

				Configure::write('Sentry.initialized', true);
            }

			static::configureScope();
            \Sentry\captureException($exception);
        }
    }

	public static function configureScope() {
		\Sentry\configureScope(function (\Sentry\State\Scope $scope) {
			/**
			 * set user identification into context
			 */
			App::uses('AuthComponent', 'Controller/Component');

			$model= Configure::read('Sentry.User.model');
			if (empty($model)) $model = 'User';

			$User = ClassRegistry::init($model);

			$mail = Configure::read('Sentry.User.email_field');
			if (empty($mail)) {
				if ($User->hasField('email')) $mail = 'email';
				else if ($User->hasField('mail')) $mail = 'mail';
			}

			$scope->setUser([
				"is_authenticated" => AuthComponent::user($User->primaryKey) ? true : false,
				"id" => AuthComponent::user($User->primaryKey),
				"username" => AuthComponent::user($User->displayField),
				"email" => AuthComponent::user($mail)
			]);

			/**
			 * set evmgr specific info
			 */
			$scope->setContext('evmgr', [
				'EVENT_DB_PREFIX' => defined('EVENT_DB_PREFIX') ? EVENT_DB_PREFIX : null,
				'EVMGR_PRECONFIG_FILE' => defined('EVMGR_PRECONFIG_FILE') ? EVMGR_PRECONFIG_FILE : null,
				'EVMGR_SETUP' => defined('EVMGR_SETUP') ? EVMGR_SETUP : null,
			]);
			$scope->setTag('evmgr.setup', defined('EVMGR_SETUP') ? EVMGR_SETUP : "none");

		});

	}

    public static function handleException($exception) {
        try {
            // Avoid bot scan errors
            if (Configure::read('Sentry.avoid_bot_scan_errors') && ($exception instanceof MissingControllerException || $exception instanceof MissingPluginException) && Configure::read('debug')==0) {
				CakeLog::debug('SentryErrorHandler: skipping by avoid_bot_scan_errors.');
                // echo Configure::read('Sentry.avoid_bot_scan_errors');
                // exit(0);
			} elseif (($skip=Configure::read('Sentry.skipExceptions'))
				&& in_array(get_class($exception), $skip)) {
				CakeLog::debug('SentryErrorHandler: skipping '.get_class($exception));
			} else {
				self::sentryLog($exception);
			}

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
