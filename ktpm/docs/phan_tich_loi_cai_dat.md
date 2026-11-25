# Báo cáo Phân tích Chuyên sâu 3 Sự cố Khi Cài đặt Môi trường Snipe-IT

**Người phụ trách:** Phan Văn Nhật Trường (`@Girrint` - MSSV: 2014503)  
**Học phần:** Kiểm thử phần mềm - Đề tài R03-K06

---

## 1. Sự cố #1: `db:seed` sập do sai tên cột trong `SettingsSeeder.php`

- **Hiện tượng:** Chạy `php artisan db:seed --force` trên máy sạch gặp exception:
  ```text
  SQLSTATE[42S22]: Column not found: 1054 Unknown column 'enable_sound' in 'SET'
  (Connection: mysql, SQL: update `users` set `enable_sound` = 1 where `id` = 1)
  ```
- **Vị trí mã nguồn:** `database/seeders/SettingsSeeder.php:71`
- **Nguyên nhân gốc (Root Cause):**
  - Migration tạo cột `2024_08_07_204014_add_play_sounds_to_profile.php:15` đặt tên là `enable_sounds` (có chữ `s` ở cuối).
  - Trong `SettingsSeeder.php:71`, tác giả viết:
    ```php
    $user->enable_sound = 1; // Sai chính tả
    ```
- **Cơ chế kích hoạt:** Chỉ xảy ra khi user `admin` đã được tạo trước (`$user = User::where('username','=','admin')->first()`).
- **Giải pháp xử lý:**
  - Trong script tự động: chạy seed trước khi tạo tài khoản admin cá nhân, hoặc sửa dòng mã thành:
    ```php
    $user->enable_sounds = 1;
    ```

---

## 2. Sự cố #2: `snipeit:create-admin` không lưu mật khẩu được chỉ định

- **Hiện tượng:** Chạy lệnh:
  ```bash
  php artisan snipeit:create-admin --username=admin --password="Admin12345!" ...
  ```
  Lệnh thông báo hoàn tất nhưng khi đăng nhập qua web form lại thất bại (`Invalid credentials`).
- **Nguyên nhân gốc:**
  - Quá trình chạy seed sau đó (`UserSeeder.php`) gọi `User::truncate()` và tạo lại user mặc định với mật khẩu `password`.
  - Hoặc cờ `--password` của command không mã hóa bcrypt đúng chuẩn của Laravel Auth.
- **Giải pháp xử lý:**
  - Dùng lệnh `tinker` để hash lại mật khẩu đúng chuẩn sau cùng:
    ```bash
    php artisan tinker --execute='$u = App\Models\User::where("username","admin")->first(); $u->password = Hash::make("Admin12345!"); $u->save();'
    ```

---

## 3. Sự cố #3: Lỗi tạo API Key bằng Passport (đã kiểm chứng lại, cuối kỳ)

- **Hiện tượng:** Trên stack dựng mới bằng `ktpm/scripts/setup_snipeit.sh` (bản giữa kỳ),
  `php artisan snipeit:make-api-key --user_id=1` thất bại:
  ```text
  LogicException  Invalid key supplied
  at vendor/league/oauth2-server/src/CryptKey.php:67
  ```
  Giả thuyết giữa kỳ ("không tìm thấy Personal Access Client") chưa đúng: lỗi xảy ra sớm hơn,
  ở bước đọc khóa RSA.
- **Nguyên nhân gốc:**
  - `Dockerfile.alpine:69-70` tạo symlink `storage/oauth-{private,public}.key` trỏ tới
    `/var/lib/snipeit/keys/`, và `docker/startup_alpine.sh` chỉ tạo thư mục đó (rỗng).
    Không có startup script nào chạy `passport:keys` / `passport:install`.
  - Khóa và personal access client chỉ được sinh ở bước 2 của **wizard cài đặt web**
    (`app/Http/Controllers/SetupController.php:257-259`) hoặc trong `upgrade.php:621-623`.
  - Script của nhóm dựng hệ thống bằng `db:seed`, bỏ qua wizard, nên không bao giờ có khóa.
  - Stack giữa kỳ "tự hết lỗi" vì ngày 12/10 đã có người chạy tay lệnh Passport
    (bảng `oauth_clients` có 2 bản ghi tạo lúc 2026-10-12 17:03:54); thao tác đó không được ghi vào script.
- **Giải pháp đã áp dụng:** `setup_snipeit.sh` chạy, với quyền user `apache`,
  `test -s storage/oauth-private.key || php artisan passport:install --no-interaction`
  (cùng điều kiện với `SetupController`, chạy lại script không sinh thêm client).
- **Kiểm chứng (28/11/2026, project Compose sạch `ktpmfresh`, volume mới):**
  `make-api-key` tạo token thành công; `GET /api/v1/hardware`, `/users`, `/licenses` trả HTTP 200
  (2558 asset, 2106 user, 4 license từ dữ liệu demo).
- **Quyết định phạm vi (#76):** API **không** đưa vào phạm vi M1/M2. Harness gọi các route web vì
  đó là nhánh có lỗi D1; nhánh API (`StoreAssetRequest`) chỉ dùng làm đối chứng trong
  `tests/Feature/Ktpm/NondeployableCheckoutOnCreateTest.php`.

---

## 4. Sự cố #4 (mới, cuối kỳ): `db:seed` chạy khi migration chưa xong

- **Hiện tượng:** Chạy `setup_snipeit.sh` trên volume mới, bước seed thất bại:
  `SQLSTATE[42S22]: Unknown column 'logo' in 'INSERT INTO'` (bảng `settings`).
  Sau khi lỗi, `migrate:status` lại cho đủ 495 migration `Ran`, 0 `Pending`.
- **Nguyên nhân gốc:** vòng chờ cũ `until php artisan migrate:status; do sleep 5; done` thoát ngay khi
  bảng `migrations` vừa tồn tại, trong lúc `startup_alpine.sh` vẫn đang chạy `migrate --force`.
  Đây là race condition: trên máy giữa kỳ (đã migrate sẵn) không lộ ra, máy sạch nhanh/chậm khác nhau
  thì lúc có lúc không.
- **Giải pháp:** chờ tới khi đầu ra `migrate:status` có `Ran` và không còn `Pending`.
- **Kiểm chứng:** chạy lại script trên volume mới: thoát mã 0, seed thành công.

---

## 5. Sự cố #5 (mới, cuối kỳ): hướng dẫn `git checkout ktpm-baseline` không chạy được

- Tag `ktpm-baseline` không tồn tại cả ở local lẫn `origin` (`git ls-remote --tags origin` rỗng).
- Kể cả checkout đúng commit pin `81586d0b83`, thư mục `ktpm/` chưa có ở commit đó nên
  `bash ktpm/scripts/setup_snipeit.sh` không chạy được.
- **Giải pháp:** README hướng dẫn clone nhánh chứa `ktpm/`; mã ứng dụng trên nhánh này giữ nguyên
  commit pin (`git diff --stat 81586d0b83 -- app database` rỗng), bản sửa D1, D2 chỉ nằm ở `ktpm/de_xuat_sua/`.
- **Log lần chạy trên máy sạch:** `ktpm/results/setup_may_sach.log` (28/11/2026).
