#!/bin/sh
# Inside the disposable CLI container. Neither server publishes a host port.
set -eu
fixtures=/checkout/tests/remote-uploads
cp -R /packages/roots/wordpress-full/. .
ln -s /checkout wp-content/plugins/gq-email
ln -s /packages/woocommerce/action-scheduler wp-content/plugins/action-scheduler
wp config create --dbname=email --dbuser=root --dbhost=db --dbpass='' --skip-salts --extra-php <<'PHP'
define('DISABLE_WP_CRON', true);
PHP
url=http://127.0.0.1:8080
wp core install --url="$url" --title=Test --admin_user=demo --admin_email=demo@example.test --skip-email --quiet
wp plugin activate gq-email
mkdir -p wp-content/mu-plugins
cp "$fixtures/fixture.php" wp-content/mu-plugins/
touch /tmp/requests.log
php -S 127.0.0.1:9000 "$fixtures/fake-r2.php" >/tmp/bucket.log 2>&1 &
php -S 127.0.0.1:8080 >/tmp/site.log 2>&1 &
trap 'if [ "$?" -ne 0 ]; then cat /tmp/site.log /tmp/bucket.log /tmp/requests.log; fi' EXIT

touch ready.txt
curl -fs --retry-connrefused --retry 5 "$url/ready.txt"
request() {
    curl -fsS --max-time 30 "$url/?case=$1"
}

for mode in immediate queued; do
    if [ "$mode" = queued ]; then
        wp plugin activate action-scheduler
    fi
    # Exclude setup via WP-CLI. Never clear the log between requests.
    baseline=$(wc -l < /tmp/requests.log)
    for status in sent failed; do
        result=$(request "$status")
        # The single worker serves this only after WordPress shutdown finishes.
        curl -fsS --max-time 30 "$url/ready.txt"
        count=$(wc -l < /tmp/requests.log)
        echo "$result: $((count - baseline)) bucket requests"
        test "$result" = "$mode-$status"
        test "$count" -eq "$baseline"
    done
done

control=$(request control)
test "$control" = uploaded
count=$(wc -l < /tmp/requests.log)
echo "Control: $((count - baseline)) bucket requests"
test "$count" -gt "$baseline"
grep -Fx 'PUT /gq-test-media/uploads/control.txt' /tmp/requests.log

logs() {
    wp eval '
        global $wpdb;
        $rows = $wpdb->get_results("SELECT subject, status FROM wp_gq_email_logs ORDER BY subject");
        foreach ($rows as $row) {
            echo "$row->subject $row->status\n";
        }
    '
}
immediate='immediate-failed failed
immediate-sent sent'
# No queued message should have been written yet.
before=$(logs)
echo "Before running Action Scheduler:"
echo "$before"
test "$before" = "$immediate"
wp action-scheduler run --hooks=gq_email_write_event
recorded=$(logs)
echo "After running Action Scheduler:"
echo "$recorded"
test "$recorded" = "$immediate
queued-failed failed
queued-sent sent"
