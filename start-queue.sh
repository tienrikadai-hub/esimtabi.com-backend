#!/bin/bash
# eSIM Du Lich - Queue Worker Startup Script
# Chỉ start nếu chưa chạy, tránh duplicate workers

if pgrep -f "artisan queue:work database" > /dev/null; then
    echo "Queue worker already running"
    exit 0
fi

cd /www/wwwroot/esimdulich-backend
nohup /www/server/php/81/bin/php artisan queue:work database --queue=default --tries=3 --timeout=120 --sleep=3 >> storage/logs/queue-worker.log 2>&1 &
echo "Queue worker started (PID: $!)"
