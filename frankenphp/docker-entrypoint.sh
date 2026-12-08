#!/bin/sh
set -e

if [ "$1" = 'frankenphp' ] || [ "$1" = 'php' ] || [ "$1" = 'bin/console' ]; then
	# Dev: the source code and vendor/ are bind-mounted from the host, so the
	# dependencies installed in the image are not used. Install them on the first
	# start and again whenever composer.lock changed (e.g. after a git pull).
	if [ "${APP_ENV:-}" != 'prod' ] && [ -f composer.lock ]; then
		LOCK_HASH=$(sha256sum composer.lock | cut -d ' ' -f 1)
		if [ -z "$(ls -A 'vendor/' 2>/dev/null)" ] || [ "$(cat vendor/.composer-lock.sha256 2>/dev/null)" != "$LOCK_HASH" ]; then
			composer install --prefer-dist --no-progress --no-interaction
			echo "$LOCK_HASH" > vendor/.composer-lock.sha256
		fi
	fi

	php bin/console -V

	echo 'Waiting for database to be ready...'
	ATTEMPTS_LEFT_TO_REACH_DATABASE=60
	until [ $ATTEMPTS_LEFT_TO_REACH_DATABASE -eq 0 ] || DATABASE_ERROR=$(php bin/console dbal:run-sql -q "SELECT 1" 2>&1); do
		if [ $? -eq 255 ]; then
			# If the Doctrine command exits with 255, an unrecoverable error occurred
			ATTEMPTS_LEFT_TO_REACH_DATABASE=0
			break
		fi
		sleep 1
		ATTEMPTS_LEFT_TO_REACH_DATABASE=$((ATTEMPTS_LEFT_TO_REACH_DATABASE - 1))
		echo "Still waiting for database to be ready... $ATTEMPTS_LEFT_TO_REACH_DATABASE attempts left."
	done

	if [ $ATTEMPTS_LEFT_TO_REACH_DATABASE -eq 0 ]; then
		echo 'The database is not up or not reachable:'
		echo "$DATABASE_ERROR"
		exit 1
	fi
	echo 'The database is now ready and reachable'

	# Only one container (the web server) runs the migrations, see compose.yaml
	if [ "${RUN_MIGRATIONS:-0}" = '1' ] && find ./migrations -iname '*.php' -print -quit | grep --quiet .; then
		php bin/console doctrine:migrations:migrate --no-interaction --all-or-nothing
	fi

	echo 'myFahrplan ready!'
fi

exec docker-php-entrypoint "$@"
