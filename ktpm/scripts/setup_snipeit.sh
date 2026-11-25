#!/usr/bin/env bash
# Dựng Snipe-IT cho đề tài R03-K06 trên máy mới.
# Chạy từ thư mục gốc của repo, trên nhánh có thư mục ktpm/ (xem ktpm/README.md).
set -euo pipefail

DC="${DC:-docker compose -f dev.docker-compose.yml}"
ADMIN_PASSWORD="${ADMIN_PASSWORD:-Admin12345!}"

echo "==> Build và khởi động 4 container"
$DC up -d --build

echo "==> Chờ MariaDB sẵn sàng"
until $DC exec -T mariadb healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; do
  sleep 3
done

echo "==> Chờ startup script chạy xong migration"
# migrate:status thành công ngay khi bảng migrations vừa có, lúc migrate còn dở;
# phải chờ tới khi không còn migration Pending, nếu không db:seed đụng bảng thiếu cột.
until status=$($DC exec -T snipeit php artisan migrate:status 2>/dev/null) \
    && grep -q Ran <<< "$status" && ! grep -q Pending <<< "$status"; do
  sleep 5
done

echo "==> Sinh dữ liệu demo (CSDL mới, chưa có user admin)"
$DC exec -T snipeit php artisan db:seed --force

echo "==> Đặt mật khẩu cho tài khoản admin (UserSeeder đặt mặc định là 'password')"
$DC exec -T -e ADMIN_PASSWORD="$ADMIN_PASSWORD" snipeit php artisan tinker --execute='
  $u = App\Models\User::where("username", "admin")->first();
  $u->password = Illuminate\Support\Facades\Hash::make(getenv("ADMIN_PASSWORD"));
  $u->save();'

echo "==> Sinh khóa Passport và personal access client cho API token"
# Wizard web (SetupController::setupMigrate) mới chạy bước này; script bỏ qua
# wizard nên phải tự chạy, nếu không snipeit:make-api-key báo "Invalid key supplied".
$DC exec -T -u apache snipeit sh -c \
  'test -s storage/oauth-private.key || php artisan passport:install --no-interaction'

$DC ps
echo
echo "Snipe-IT : http://localhost:8000  (admin / ${ADMIN_PASSWORD})"
echo "MailHog  : http://localhost:8025"
