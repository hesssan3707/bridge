# Bybit candle collection

Run the migrations before starting the collectors. Install Node.js and the WebSocket client once per deployment:

```sh
php artisan migrate
cd resources/stream
npm ci
cd ../..
```

Run `php artisan prices:stream` as a long-running process. On a server, use a process supervisor to start it after boot and restart it after a failure. For example, a Supervisor configuration can run `php /path/to/bridge/artisan prices:stream` from the project directory with `autorestart=true` and an appropriate application user. On Windows, run the same command in a separate terminal while developing. Do not start this process from the per-minute cron job.

Run Laravel's scheduler separately, using `php artisan schedule:work` locally or the usual per-minute `php artisan schedule:run` cron entry on the server. It runs `prices:save` to reconcile closed candles and recover gaps after a disconnection. The stream subscribes to public Bybit and WEEX futures k-lines and does not require an API key.

For each active exchange, market and timeframe, reconciliation checks candle timestamps in the active `prices` table for gaps. Archived candles are considered complete and are not checked. A gap triggers a historical request on the next scheduler run; otherwise a successful exchange check is repeated after 15 minutes. Only closed candles are reconciled. Failed or empty requests are retried on later runs, and unfinished pages resume from saved progress within active history. A missing or damaged portion within an existing candle is corrected by the periodic closed-candle check, not by timestamp gap detection. If no active history exists, the initial request is limited to the latest 100 WEEX or 1,000 Bybit candles.

Scheduled candle reconciliation and archive output is appended to a daily `storage/logs/prices-scheduler-YYYY-MM-DD.log` file; background task output is not shown in the scheduler terminal. Logs older than seven days are removed daily. On Windows, view today's output live in another PowerShell window with `Get-Content "storage/logs/prices-scheduler-$(Get-Date -Format yyyy-MM-dd).log" -Tail 30 -Wait`; restart this command after midnight to follow the new file. Run `php artisan prices:save` directly to see reconciliation output in the current terminal.

The charts refresh approximately every three seconds and load older candles from the database as the user scrolls. Older candles are archived at timeframe-specific retention boundaries. The WebSocket worker must be running for live updates; restart it after deploying changes to its PHP service. Disabling an exchange pauses its collectors while preserving its stored history.
