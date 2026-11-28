# KTPM R03-K06 – Kiểm thử tổ hợp Pairwise cho Snipe-IT

Thư mục này chứa toàn bộ tài liệu và mã kiểm thử của nhóm cho đề tài **R03 – K06**
(học phần Kiểm thử phần mềm, Khoa CNTT, Trường Đại học Đà Lạt).
Phần còn lại của repo là mã nguồn Snipe-IT gốc, giữ nguyên tại commit đã pin (`app/` không bị sửa).
Các test trong `tests/Feature/Ktpm/` vì thế **đỏ có chủ đích** ở những ca tái hiện defect D1, D2.

| Mục | Giá trị |
|---|---|
| Hệ thống kiểm thử | [grokability/snipe-it](https://github.com/grokability/snipe-it) – quản lý tài sản CNTT |
| Kỹ thuật | K06 – Combinatorial / Pairwise Testing |
| Commit pin | `81586d0b830c3a50d867b4382a0784f1ee705207` (mã ứng dụng gốc; nhánh này chỉ thêm `ktpm/` và `tests/`) |
| Phiên bản ứng dụng | v8.8.0 – build 25378 |
| Quản lý công việc | GitHub Project "Kiểm thử phần mềm" + Issues của repo |

## Thành viên

| Thành viên | GitHub |
|---|---|
| Trần Nguyễn Tuấn Anh | [@dopaemon](https://github.com/dopaemon) |
| Nguyễn Minh Anh | [@MinhAnhhhhhh](https://github.com/MinhAnhhhhhh) |
| Nguyễn Ngọc Hân | [@Ericismee](https://github.com/Ericismee) |
| Phan Văn Nhật Trường | [@Girrint](https://github.com/Girrint) |
| Lê Thị Mai Anh | [@maianhtl](https://github.com/maianhtl) |

## Cấu trúc thư mục

```text
ktpm/
  README.md                    # Tài liệu on-boarding (file này)
  models/
    m1.pict, m2.pict, m3.pict  # Mô hình PICT chính thức (cuối kỳ)
    generate_suites.py         # Sinh bộ 2-way, 3-way, ngẫu nhiên, vét cạn + đo độ phủ t-way
    oracle_m1_m2.md            # Bảng oracle M1, M2
    pairwise_estimate.py, *_draft.tsv, *_full.pict   # Bản giữa kỳ, giữ để đối chiếu
  cases/                       # Bộ ca do generate_suites.py sinh (<m>_<bộ>.tsv)
  scripts/
    setup_snipeit.sh           # Dựng hệ thống từ máy sạch
    run_pairwise_tests.sh      # Sinh ca + chạy harness PHPUnit, xuất JUnit XML
    analyze_results.py         # Bảng metrics và lớp lỗi từ JUnit XML
    mutation_test.py           # Đánh giá khả năng phát hiện lỗi bằng mutant
  de_xuat_sua/                 # D1.patch, D2.patch: đề xuất sửa kèm RCA, KHÔNG áp vào mã được kiểm thử
  results/                     # Log, JUnit XML, metrics (ban_goc/ = mã pin, sau_sua*/ = xác nhận oracle)
  docs/
    ket_qua_kiem_thu.md        # Phần G: metrics, defect, RCA, đánh giá
    phan_tich_loi_cai_dat.md   # Phần C/H: sự cố cài đặt và cách sửa
    figures/                   # Sơ đồ use case, kiến trúc, luồng checkout

tests/Support/ProvidesPictCases.php          # Data provider đọc ktpm/cases/*.tsv
tests/Feature/Ktpm/CreateAssetPairwiseTest.php         # Harness M1
tests/Feature/Ktpm/CheckoutPermissionPairwiseTest.php  # Harness M2
tests/Feature/Ktpm/AssetIndexFilterPairwiseTest.php    # Harness M3
tests/Feature/Ktpm/NondeployableCheckoutOnCreateTest.php  # Test hồi quy defect D1
tests/Feature/Ktpm/SortAssetsByAssignedToTest.php       # Test hồi quy defect D2
```

## Môi trường

- Máy host chỉ cần **Docker Desktop** (Compose v2) và **Git**; không cần cài PHP, Composer, MariaDB hay Node.
- Các cổng **8000**, **3306**, **8025** phải trống.

| Thành phần | Phiên bản | Nguồn |
|---|---|---|
| PHP / Laravel | 8.4.21 / 12.69.3 | `php -v`, `composer.lock` |
| MariaDB | 11.4.7 | `dev.docker-compose.yml` |
| Redis | 7.4.3 | `dev.docker-compose.yml` |
| MailHog | v1.0.1 | `dev.docker-compose.yml` |
| Biến môi trường | `.env.dev.docker` | dùng chung cho `snipeit` và `mariadb` |

## Cài đặt nhanh

```bash
git clone https://github.com/dopaemon/snipe-it.git
cd snipe-it
bash ktpm/scripts/setup_snipeit.sh
```

Sau khi chạy xong:

- Ứng dụng: http://localhost:8000 – tài khoản `admin` / `Admin12345!`
- Hộp thư dev (MailHog): http://localhost:8025

### Lưu ý quan trọng

1. **Seed trước, đặt mật khẩu sau.** `UserSeeder` gọi `User::truncate()` rồi tạo lại user `admin`
   với mật khẩu mặc định `password`, nên mọi tài khoản tạo trước khi seed đều bị ghi đè.
2. **Lỗi seed `enable_sound`.** Nếu đã có user `admin` trước khi chạy `db:seed`,
   `SettingsSeeder.php:71` ghi cột `enable_sound` trong khi migration tạo `enable_sounds` → lỗi
   `Unknown column`. Chạy seed trên CSDL mới (như script) thì không gặp.
3. **API token.** Script đã tự chạy `passport:install` (bước mà wizard web vẫn làm), nên
   `docker exec snipeit php artisan snipeit:make-api-key --user_id=1` dùng được ngay.
   Chi tiết: `docs/phan_tich_loi_cai_dat.md`, sự cố #3.
4. Dự án dùng **Laravel Mix**, không có `npm run build`; dùng `npm run dev` / `npm run prod`.

## Mô hình pairwise

| Mô hình | Đối tượng | Tham số | Tổ hợp hợp lệ | 2-way | 3-way |
|---|---|---|---|---|---|
| M1 | Form tạo tài sản (`POST /hardware`) | 8 | 3.456 | 18 | 65 |
| M2 | Quyền checkout 5 loại đối tượng | 5 | 120 | 16 | 38 |
| M3 | Danh sách / lọc / sắp xếp tài sản (`GET /api/v1/hardware`) | 11 | 368.640 | 85 | 640 |

M1 bỏ ràng buộc `Status <> Deployable => Checkout = Khong` của giữa kỳ, vì ràng buộc đó loại
đúng các ca âm cần kiểm tra (xem `models/m1.pict`).

## Chạy kiểm thử

Không cần cài PHP hay PICT trên máy host: dựng image có PHP 8.4, PICT và Python một lần.

```bash
docker build -t ktpm-php - < ktpm/Dockerfile.test
alias ktpm='docker run --rm -v "$PWD":/app -e DB_CONNECTION=sqlite_testing ktpm-php'
ktpm composer install --no-interaction --no-scripts
ktpm sh -c 'cp -n .env.testing.example .env.testing; cp -n .env.testing.example .env; php artisan key:generate; php artisan passport:keys'
```

Sinh bộ ca (ghi vào `ktpm/cases/`) và in độ phủ 2-way / 3-way:

```bash
ktpm python3 ktpm/models/generate_suites.py
```

Chạy harness với một bộ ca (`KTPM_SUITE` = `2way` mặc định, `3way`, `random`, `neg2way`, `neg3way`, `full`;
M3 không có `full`, `neg*` chỉ có ở M1):

```bash
ktpm php artisan test --compact tests/Feature/Ktpm
docker run --rm -v "$PWD":/app -e DB_CONNECTION=sqlite_testing -e KTPM_SUITE=3way ktpm-php \
  php artisan test --compact tests/Feature/Ktpm
```

Chạy mọi bộ, xuất JUnit XML + log vào `ktpm/results/`, rồi lập bảng metrics:

```bash
ktpm bash ktpm/scripts/run_pairwise_tests.sh 2way 3way random neg2way neg3way
ktpm python3 ktpm/scripts/analyze_results.py ktpm/results
```

Mutation testing (11 lỗi cài cố ý, khoảng 10 phút; script sửa file tại chỗ rồi khôi phục,
nên chạy trên cây làm việc sạch):

```bash
ktpm python3 ktpm/scripts/mutation_test.py
```

Bộ `full` của M1 có 3.456 ca, mất khoảng 10 phút.

### Cấu hình test

| Mục | Giá trị | Ở đâu |
|---|---|---|
| Image chạy test | PHP 8.4 CLI + Composer + Python 3 + PICT (commit `ab76c25`, build từ nguồn) | `ktpm/Dockerfile.test` |
| CSDL test | SQLite `:memory:`, rollback sau mỗi ca (`LazilyRefreshDatabase` trong `tests/TestCase.php`) | `DB_CONNECTION=sqlite_testing`, `config/database.php` |
| Cấu hình PHPUnit | `phpunit.xml` gốc của Snipe-IT, không sửa | `phpunit.xml` |
| Biến môi trường | `.env.testing` sao từ `.env.testing.example`, khóa app và khóa Passport sinh mới | lệnh `key:generate`, `passport:keys` ở trên |
| Chọn bộ ca | biến `KTPM_SUITE` (mặc định `2way`) | `tests/Support/ProvidesPictCases.php` |
| Hạt giống ngẫu nhiên | bộ `random`: seed `20261128`; PICT không dùng `/r` nên bộ 2-way/3-way tất định | `ktpm/models/generate_suites.py` |
| Thiết lập mặc định mỗi ca | cài đặt mặc định của `Tests\TestCase`; FMCS (M1, M2, M3), floater và hiện lưu trữ (M3) bật/tắt theo tham số của ca | các harness trong `tests/Feature/Ktpm/` |
| Máy đã chạy | macOS 26.7 (arm64) + Docker Desktop | `ktpm/results/` |

### CI/CD (GitHub Actions)

`.github/workflows/ktpm-pairwise.yml` chạy tự động khi push lên nhánh `ktpm/**`, khi mở PR, hoặc bấm tay
(tab Actions → "KTPM - Kiểm thử tổ hợp (PICT)" → Run workflow, chọn bộ ca). Mỗi lần chạy:

1. dựng đúng image `ktpm/Dockerfile.test` (PHP 8.4, PICT pin `ab76c25`) như máy local;
2. sinh lại bộ ca bằng PICT và **đỏ nếu khác** bộ ca đã commit (bảo đảm số liệu báo cáo tái lập được);
3. chạy harness M1, M2, M3 (mặc định `2way neg2way 3way`, khoảng 6 phút) và test tái hiện D1, D2;
4. ghi bảng kết quả lên trang Summary, gắn annotation `D1`, `D2` cho từng lớp lỗi, tải JUnit XML + log lên Artifacts;
5. D1, D2 là **defect đã biết** (`KTPM_KNOWN="D1 D2"`): mỗi lần chạy phải bắt lại được cả hai, hiện thành
   annotation cảnh báo (vàng) kèm số ca, và job **xanh**. Job **đỏ** khi:
   - có ca đỏ không thuộc lớp nào đã biết (annotation `khác: ...`): lỗi mới hoặc oracle sai, cần người xem;
   - D1 hoặc D2 không còn bị phát hiện: bộ ca/harness yếu đi, hoặc mã đã sửa lỗi (khi đó bỏ khỏi `KTPM_KNOWN`).

   Bấm tay với bộ ca khác mặc định thì `KTPM_KNOWN` để trống: mọi ca đỏ đều làm job đỏ.

Workflow cũ `ktpm-php-tests.yml` chỉ chạy testsuite `Unit`, không bị ảnh hưởng.

## Tiến độ

| Phần | Nội dung | Trạng thái |
|---|---|---|
| A–C | Phân tích hệ thống, kiến trúc, môi trường | Hoàn thành (giữa kỳ) |
| D | Kế hoạch kỹ thuật pairwise | Hoàn thành |
| E | Mô hình PICT, oracle, bộ ca 2/3-way | Hoàn thành |
| F | Harness PHPUnit, JUnit XML | Hoàn thành |
| G | So sánh 2-way/3-way/ngẫu nhiên, defect D1, D2, mutation | Hoàn thành – `docs/ket_qua_kiem_thu.md` |
| H | Tái lập trên máy sạch | Đã chạy trên Compose project mới (`results/setup_may_sach.log`); cần thử thêm trên máy thành viên khác |

Chi tiết từng việc xem trong Issues và GitHub Project của repo.
