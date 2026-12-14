#!/usr/bin/env bash
# Rebuild one environment from scratch and run every test suite.
# Usage: ./run-all.sh test|legacy
set -u
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")"
ENV=$1; PORT=$([ "$ENV" = test ] && echo 8095 || echo 8096); P=$([ "$ENV" = test ] && echo A || echo B)
DC="docker compose -f docker-compose.$ENV.yml"
C="$DC exec -T cli wp --path=/var/www/html"
mkdir -p results

$DC down -v >/dev/null 2>&1
$DC up -d >/dev/null 2>&1
for i in $(seq 1 30); do $DC exec -T db mariadb -uwp -pwp -e 'select 1' wp >/dev/null 2>&1 && break; sleep 2; done
if [ "$ENV" = legacy ]; then $C core download --version=6.4.5 --force --skip-content | tail -1; fi
$C core install --url=http://localhost:$PORT --title=Relkit$P --admin_user=admin --admin_password=admin --admin_email=admin@example.test --skip-email | tail -1
if [ "$ENV" = legacy ]; then $C theme install twentytwentyfour --activate 2>&1 | tail -1; fi
for k in WP_DEBUG WP_DEBUG_LOG; do $C config set $k true --raw >/dev/null; done
$C config set WP_DEBUG_DISPLAY false --raw >/dev/null
$DC exec -T cli bash -c 'mkdir -p /var/www/html/wp-content/mu-plugins && cp /tests/mu-test.php /var/www/html/wp-content/mu-plugins/'
$DC exec -T cli bash -c "cp /tests/yarpp-template-test.php \$(wp --path=/var/www/html eval 'echo get_stylesheet_directory();')/"
$C rewrite structure '/%postname%/' >/dev/null
$C eval-file /tests/seed.php
# The first front-end view makes WordPress create a wp_navigation post; do it now so the posts table
# (and so FULLTEXT relevance, which depends on the row count) is the same for YARPP and Related Kit.
curl -s -o /dev/null http://localhost:$PORT/; curl -s -o /dev/null "http://localhost:$PORT/?p=$($C eval '$i=get_option("relkit_test_ids"); echo $i["posts"][1];')"
echo "posts rows after warm-up: $($C db query 'SELECT COUNT(*) FROM wp_posts' --skip-column-names)"
for u in editor author subscriber; do $C user create $u $u@example.test --role=$u --user_pass=$u >/dev/null; done

./switch-test.sh $ENV 2>&1 | tee results/$P-switch-test.txt
python -I functional_tests.py $ENV 2>&1 | tee results/$P-functional.txt

if [ "$ENV" = test ]; then
	$C plugin install plugin-check --activate 2>&1 | tail -1
	./pc.sh ALL 2>&1 | tee results/A-plugin-check.txt
fi
