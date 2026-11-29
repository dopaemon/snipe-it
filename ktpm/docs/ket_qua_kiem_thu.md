# Kết quả kiểm thử tổ hợp – Phần E–H (cuối kỳ)

Ngày chạy: 28/11/2026. Môi trường: image `ktpm/Dockerfile.test` (PHP 8.4.28, PICT commit `ab76c25`,
Python 3.13), SQLite, mã Snipe-IT tại commit pin `81586d0b83`.
Số liệu thô: `ktpm/results/` (JUnit XML, log, `coverage.txt`, `mutation.tsv`).

## 1. Mô hình và bộ ca

| Mô hình | Tham số | Tổ hợp hợp lệ | Bộ | Số ca | Phủ 2-way | Phủ 3-way |
|---|---|---|---|---|---|---|
| M1 – tạo tài sản | 8 | 3.456 | 2way | 18 | 229/229 | 799/1289 |
| | | | 3way | 65 | 229/229 | 1289/1289 |
| | | | random (seed 20261128) | 18 | 193/229 | 640/1289 |
| | | | neg2way (`m1neg.pict`) | 33 | 226/229 * | 986/1289 |
| | | | neg3way | 97 | 226/229 * | 1240/1289 |
| M2 – quyền checkout | 5 | 120 | 2way | 16 | 82/82 | 131/210 |
| | | | 3way | 38 | 82/82 | 210/210 |
| | | | random | 16 | 66/82 | 107/210 |
| M3 – danh sách / lọc / sắp xếp tài sản | 11 | 368.640 ** | 2way | 85 | 833/833 | 5884/8966 |
| | | | 3way | 640 | 833/833 | 8966/8966 |
| | | | random | 85 | 749/833 | 5366/8966 |

\* 3 cặp thiếu là các cặp gồm hai giá trị âm (`CongTyKhac`, `FieldsetBatBuoc`, `Am`); PICT cố ý không ghép
chúng vì mỗi ca chỉ được có một lý do bị từ chối.

\** M3 không có ràng buộc; không chạy vét cạn (368.640 ca × ~0,38 s ≈ 39 giờ). Bộ random của M3 chọn ngẫu nhiên từng
giá trị (seed 20261128), độ phủ đo trên tích Descartes.

**Sửa số liệu giữa kỳ (Bảng 4.4).** Bảng 4.4 ghi 3-way là 220 (M1) và 82 (M2), không khớp với nguồn nào.
Chạy PICT trên mô hình giữa kỳ (M1 còn ràng buộc, 1.512 tổ hợp) cho 21 ca 2-way, 73 ca 3-way; M2 là 16 / 38.
Script greedy `pairwise_estimate.py` cho 20 / 74 và 16 / 39. Báo cáo cuối kỳ dùng số của PICT.

**Thay đổi so với giữa kỳ.** M1 bỏ ràng buộc `Status <> Deployable => Checkout = Khong`. Ràng buộc
này loại khỏi bộ ca đúng những tổ hợp cần kiểm tra là hệ thống có từ chối hay không. Nếu giữ lại,
defect D1 bên dưới không thể bị phát hiện.

**Oracle** (cài trong `expectAccepted()` / `expectCheckedOut()` của hai harness):

- M1 được chấp nhận khi và chỉ khi: công ty không phải công ty khác, model không có fieldset bắt buộc
  (harness không điền custom field), giá ≥ 0, và nếu có checkout thì trạng thái phải là Deployable.
  Khi chấp nhận: tạo đủ số tag, `company_id` = công ty của actor, đúng location/supplier,
  `assigned_to`/`assigned_type` đúng đích.
- M2 checkout thành công khi và chỉ khi actor có quyền, và (FMCS tắt hoặc cùng công ty hoặc
  Superuser checkout sang Location). Ngoại lệ cuối lấy từ `CompanyableTrait::canCheckoutTo()`
  (`app/Models/Traits/CompanyableTrait.php:86`): khi `scope_locations_fmcs` tắt, đích Location
  được miễn kiểm tra công ty.
- M3 (`GET /api/v1/hardware`): mỗi ca dựng 18 tài sản cố định (3 nhóm công ty × 6 loại: sẵn sàng,
  đã giao, pending, archived, undeployable, đã xóa). Oracle `expectListed()` tính từ mô tả dữ liệu, không
  đọc mã: tài sản hiện ra khi và chỉ khi qua được phạm vi công ty (FMCS, floater), `status_type`,
  `status_id`, `show_archived_in_list`, `company_id`, tìm kiếm thường hoặc nâng cao (JSON, phủ định `!`,
  `is:null`, `filter_operator=or`) và `category_id`. Harness so tập id, `total`, và nếu có `sort` thì
  kiểm tra thứ tự tăng dần theo **tên đang hiển thị** ở cột đó.

## 2. Kết quả chạy

Mã được kiểm thử là bản pin, **không sửa**. Cột cuối chỉ để xác nhận oracle: tạm áp bản sửa đề xuất
(`ktpm/de_xuat_sua/`) thì mọi ca đỏ chuyển xanh, nghĩa là các ca đỏ đều do defect chứ không do test viết sai.

| Mô hình | Bộ | Số ca | Ca đỏ trên mã pin | Ca đỏ khi tạm áp đề xuất sửa | Thời gian |
|---|---|---|---|---|---|
| M1 | 2way | 18 | 4 | 0 | 9 s |
| M1 | 3way | 65 | 9 | 0 | 16 s |
| M1 | random | 18 | 3 | 0 | 9 s |
| M1 | neg2way | 33 | 9 | 0 | 7 s * |
| M1 | neg3way | 97 | 26 | 0 | 15 s * |
| M1 | full | 3.456 | 576 | 0 | 613 s |
| M2 | 2way / 3way / random / full | 16 / 38 / 16 / 120 | 0 | 0 | 8 / 11 / 8 / 28 s |
| M3 | 2way | 85 | **0** | 0 | 36 s |
| M3 | 3way | 640 | **1** (D2) | 0 | 245 s |
| M3 | random | 85 | 0 | 0 | 35 s |

\* Bộ neg chạy trên SQLite in-memory (`sqlite_testing`), các bộ khác chạy trên file SQLite, nên thời gian không so sánh trực tiếp được.
Số liệu thô trên mã pin: `results/ban_goc/` (mọi bộ trừ M1 full) và `results/truoc_sua/` (M1 full).
Xác nhận oracle: `results/sau_sua/`, `results/sau_sua_d2/`. Test tái hiện D1, D2: `results/ban_goc/TaiHienDefect.xml`
(8 test, 5 đỏ: 3 ca web của D1, 2 ca của D2; 3 ca API đối chứng xanh).

Với M1, mọi ca đỏ đều thuộc **một** lớp lỗi D1 (`analyze_results.py`). Bộ full xác nhận không còn lớp
lỗi nào khác trong không gian mô hình: 576 = 8 tổ hợp (Company, Model, Cost) hợp lệ × 72, nghĩa là D1
chỉ lộ khi không có giá trị nào khác làm request bị từ chối trước.

Bộ đầy đủ test hiện có của Snipe-IT (5.105 test) chạy xanh trên commit pin, tức là chính bộ test của dự án
không bắt được D1 và D2.

## 3. Danh sách defect và phân tích nguyên nhân gốc

### D1 – Form web tạo tài sản cho checkout dù trạng thái không deployable

| Mục | Nội dung |
|---|---|
| Mức độ | Trung bình: sai dữ liệu nghiệp vụ, không lộ quyền |
| Phát hiện bởi | M1 2way ca #01, #05, #08, #14 (và mọi bộ M1 khác) |
| Tái hiện | `POST /hardware` với `status_id` là nhãn Archived/Pending/Undeployable, `assigned_user` = 1 user bất kỳ |
| Mong đợi | Bị từ chối với lỗi `admin/hardware/form.asset_not_deployable` (như API) |
| Thực tế | Tài sản được tạo, `assigned_to` = user, có log `checkout`. Tài sản Archived đang "được cấp phát" |
| Nguyên nhân gốc | `app/Http/Requests/CreateMultipleAssetRequest.php` lấy rule từ `Asset::$rules` mà không thêm `AssetCannotBeCheckedOutToNondeployableStatus`; chỉ `StoreAssetRequest` (API) có rule này (`StoreAssetRequest.php:62`). `AssetsController::store()` gọi `$asset->checkOut()` vô điều kiện (dòng 284–285), và `Asset::checkOut()` không kiểm tra `availableForCheckout()`. Comment trong file (`// should I extend from StoreAssetRequest? FIXME`) cho thấy hai request bị tách và lệch nhau |
| Test tái hiện | `tests/Feature/Ktpm/NondeployableCheckoutOnCreateTest.php`: 3 ca web **đỏ** trên mã pin; 3 ca API xanh (đối chứng: cùng dữ liệu, khác đường vào) |
| Đề xuất sửa | `ktpm/de_xuat_sua/D1.patch` (thêm rule vào `status_id`, 3 dòng). **Không áp vào mã được kiểm thử**; chỉ dùng để xác nhận oracle (mục 2) và làm mã nền cho mutation (mục 4) |

### D2 – Sắp xếp danh sách tài sản theo "Checked out to" sai khi người giữ là location hoặc asset

| Mục | Nội dung |
|---|---|
| Mức độ | Thấp: sai thứ tự hiển thị, không sai dữ liệu. Ảnh hưởng cả trang danh sách tài sản và màn hình bulk (`BulkAssetsController`) |
| Phát hiện bởi | M3 3way ca #83 `Superuser,Bat,Tat,Bat,Deployed,Khong,Khong,JsonHoac,Khong,Location,assigned_to` |
| Tái hiện | Giao tài sản X cho location id N, có user id N tên "Mai". `GET /api/v1/hardware?sort=assigned_to&order=asc` |
| Mong đợi | X xếp theo tên location (tên đang hiện ở cột "Checked out to") |
| Thực tế | X xếp theo tên **user id N** – một người không liên quan; nếu không có user id N thì X bị xếp như chưa giao |
| Nguyên nhân gốc | `Asset::scopeOrderAssigned()` join `users` theo `assets.assigned_to = users.id` mà không xét `assigned_type`. `assigned_to` là khóa đa hình (user / location / asset). Các join khác trong cùng file (`advancedTextSearch`, dòng 1600–1642) đều có điều kiện `assigned_type`; riêng hai scope sắp xếp thì không. `scopeOrderByJobTitle()` mắc đúng lỗi này |
| Test tái hiện | `tests/Feature/Ktpm/SortAssetsByAssignedToTest.php`: 2 test (assigned_to, jobtitle) **đỏ** trên mã pin |
| Đề xuất sửa | `ktpm/de_xuat_sua/D2.patch`: join theo `assigned_type`, sắp xếp theo tên đang hiển thị. Không áp vào mã được kiểm thử |

**Vì sao 2way bỏ sót.** Cả 4 ca 2way có cặp (`DoiTuongGiu=Location`, `SapXep=assigned_to`) đều kèm một bộ lọc
loại hết tài sản đã giao (Requestable, RTD, `status_id=Archived`, lọc công ty A). Kết quả rỗng ở đúng phần
cần so, nên lỗi bị che (masking, như MU06). Lỗi chỉ lộ khi thêm điều kiện thứ ba làm tài sản đã giao hiện
ra (ở #83 là `LoaiTrangThai=Deployed`), tức là tương tác 3 tham số. Bộ random cùng kích thước cũng bỏ sót.

### Lỗi oracle O1 (không phải defect)

3way M2 ca #05 `Superuser,Bat,KhacCongTy,Asset,Location` đỏ với oracle bản đầu ("khác công ty thì luôn bị từ
chối"). Đọc mã cho thấy đây là hành vi thiết kế (xem oracle M2 ở trên). Bảng oracle giữa kỳ
(`models/oracle_m1_m2.md`) thiếu ngoại lệ này. Bộ 2way không chứa tổ hợp đó nên không lộ ra.

### Sự cố môi trường (ngoài phạm vi mô hình)

Sự cố #3, #4, #5 trong `phan_tich_loi_cai_dat.md`: Passport chưa sinh khóa, race giữa migrate và seed, tag
`ktpm-baseline` không tồn tại. Kiểm thử pairwise không thể phát hiện các lỗi này vì chúng không phải tham
số của M1/M2. Chúng lộ ra khi chạy thử tái lập trên Compose project sạch.

## 4. Đánh giá khả năng phát hiện lỗi (mutation testing)

Câu hỏi cần trả lời: *nếu bộ test xanh, có nghĩa là hệ thống không có lỗi không?* Để đo, cài 11 lỗi cố ý
(`scripts/mutation_test.py`) vào mã đã sửa, rồi xem bộ nào phát hiện (X).

| Mutant | Lỗi cài vào | 2way | 3way | random | neg2way | neg3way | full |
|---|---|---|---|---|---|---|---|
| MU01 | Bỏ kiểm tra deployable (D1) | X | X | X | X | X | |
| MU02 | Cho giá âm | X | X | X | X | X | |
| MU03 | Âm thầm đổi công ty khác về công ty actor | X | X | X | X | X | |
| MU04 | Chỉ chặn Archived | X | X | X | X | X | |
| MU05 | Tạo nhưng không checkout | X | X | - | X | X | |
| MU06 | Mất supplier khi Tag=Nhieu ∧ Location có ∧ Supplier có | - | - | X | X | X | |
| MU07 | Bỏ kiểm tra công ty khi đích là User | X | X | - | | | X |
| MU08 | canCheckoutTo coi như FMCS tắt | X | X | X | | | X |
| MU09 | Policy checkout luôn cho phép | X | X | X | | | X |
| MU10 | Bỏ điều kiện `scope_locations_fmcs` (tương đương) | - | - | - | | | - |
| MU11 | License→Asset bỏ qua FMCS (tương tác 5 tham số) | - | X | - | | | X |

![Số mutant bị phát hiện theo bộ ca](figures/mutation-score.svg)

Điểm mutation (không tính MU10): M1 2way 5/6, 3way 5/6, random 5/6, **neg2way 6/6**; M2 2way 3/4,
**3way 4/4**, random 2/4, full 4/4.

Nhận xét:

1. **Masking là điểm yếu lớn nhất của mô hình giữa kỳ.** MU06 là lỗi tương tác 3 tham số. Bộ 3way phủ bộ ba
   đó 5 lần, nhưng cả 5 ca đều đồng thời có giá trị khiến request bị từ chối (công ty khác, fieldset
   bắt buộc, giá âm), nên không chạm tới đoạn mã lỗi. Cả bộ 2way chỉ có 2/18 ca đi được tới luồng
   thành công (3way: 8/65). Đánh dấu giá trị âm `~` trong PICT (`m1neg.pict`) đưa con số lên 8/33 và bắt được MU06
   bằng 2-way, rẻ hơn 3way (33 ca so với 65 ca).
2. **Pairwise mạnh hơn ngẫu nhiên cùng kích thước nhưng không tuyệt đối.** Ngẫu nhiên bỏ sót MU05, MU07
   (thiếu cặp cần thiết, chỉ phủ 193/229 và 66/82 cặp) nhưng tình cờ bắt được MU06. Bảo đảm của pairwise
   là bảo đảm về độ phủ cặp, không phải về lỗi.
3. **Lỗi cần tương tác bậc cao có thể lọt.** MU11 chỉ lộ ra khi đủ 5 điều kiện. 2way bỏ sót; 3way bắt được
   vì một ca 3way tình cờ chứa đủ tổ hợp. Đó là may mắn, không phải bảo đảm.
4. **MU10 là mutant tương đương.** Với cấu hình mặc định (`scope_locations_fmcs = 0`) mã đột biến có hành
   vi y hệt mã gốc, nên không bộ nào, kể cả vét cạn, có thể giết được nó. Đây chính là trường hợp "không
   có lỗi thì chạy bao lâu cũng không đỏ". Muốn phân biệt phải đưa `scope_locations_fmcs` thành tham số.

### Trả lời câu hỏi "nếu code không có lỗi thì test 10.000 năm cũng không ra lỗi?"

Đúng: bộ test có tính tất định (cùng ca, cùng dữ liệu), nên chạy lại bao nhiêu lần cũng cho cùng kết quả.
Nếu code không có lỗi trong phạm vi các ca đó, bộ test xanh mãi. Nhưng chiều ngược lại **không** đúng:
xanh không có nghĩa là không có lỗi. Kiểm thử chỉ chứng minh được lỗi **có mặt**, không chứng minh được
lỗi **vắng mặt** (Dijkstra). Bộ pairwise xanh chỉ nói rằng:

- không có lỗi nào bị kích hoạt bởi một giá trị đơn lẻ hoặc một cặp giá trị **trong mô hình**,
- với điều kiện oracle đúng (O1 cho thấy oracle cũng có thể sai) và không bị masking (MU06),
- và chỉ trong các giá trị đại diện đã chọn. Lỗi ở biên (giá = 0,01; tag dài 255 ký tự), ở tham số
  không mô hình hóa (`scope_locations_fmcs`, quyền bulk, API) hay ở môi trường (Passport, race migrate)
  nằm ngoài tầm với.

Muốn biết một bộ test "mạnh" tới đâu thì phải đo bằng lỗi cài cố ý như mục này, không phải bằng việc nó
chạy xanh bao lâu.

## 5. Bằng chứng độ phủ

- Độ phủ tổ hợp: bảng ở mục 1 (`results/coverage.txt`). 2way và 3way đạt 100% bậc tương ứng.
- Độ phủ dòng mã (pcov, chỉ chạy harness): `CreateMultipleAssetRequest` 90,6%; `CompanyableTrait` 57,7%
  (2way) → 69,2% (3way); các controller checkout 15–33% vì mỗi file chứa cả method bulk/show nằm ngoài
  phạm vi (`results/code_coverage_2way.txt`, `_3way.txt`).

## 6. Tái lập

Toàn bộ số liệu trên tái lập bằng các lệnh trong `ktpm/README.md`, mục "Chạy kiểm thử". Lưu ý:

- Bộ ca phụ thuộc phiên bản PICT. PICT v3.7.4 sinh bộ ca khác với commit `ab76c25` đã dùng, nên
  `Dockerfile.test` pin theo commit.
- PICT đọc sai mô hình có ký tự UTF-8 dưới locale `C` ("Order cannot be larger than number of
  parameters"), nên image đặt `LC_ALL=C.UTF-8`.
- `setup_snipeit.sh` đã chạy thành công từ volume trống (Compose project riêng `ktpmfresh`).
- **GitHub Actions** (`ktpm-pairwise.yml`, lần chạy 46100124756, 28/11/2026, `ubuntu-latest`,
  7 phút 30 giây): bộ ca PICT sinh lại trên Linux trùng bộ đã commit; số ca đỏ trùng bảng mục 2
  (M1 2way 4, neg2way 9, 3way 9; M3 3way 1; M2 0). Lần đó job đỏ với annotation D1 (22 ca) và D2 (1 ca).
  Sau khi D1, D2 được khai báo là defect đã biết (`KTPM_KNOWN`), lần chạy 46113280765
  xanh với hai cảnh báo D1, D2 cùng số ca; job chỉ đỏ khi có ca đỏ mới hoặc D1/D2 không còn bị bắt.

## 7. Đánh giá tính khả thi khi áp dụng kiểm thử tổ hợp cho Snipe-IT

### 7.1. Chi phí

| Hạng mục | M1 | M2 | M3 | Ghi chú |
|---|---|---|---|---|
| Mô hình PICT (dòng tham số) | 8 | 8 | 11 | Sinh ca gần như tức thì |
| Harness + oracle (dòng PHP) | 121 | 109 | 212 | Phần tốn công nhất |
| Hạ tầng dùng chung | | | | `ProvidesPictCases` 31, `generate_suites.py` 75, `run_pairwise_tests.sh` 27 dòng |

Chi phí chính **không** nằm ở việc sinh ca mà ở hai việc PICT không làm hộ:

1. **Oracle**: với mỗi tổ hợp phải tính được kết quả đúng mà không đọc mã. M3 cần mô tả hành vi của 11 tham số
   (phạm vi công ty, floater, 8 loại trạng thái, 10 kiểu tìm kiếm, thứ tự sắp xếp) thành một hàm. Oracle
   viết sai sẽ báo lỗi giả (O1).
2. **Dữ liệu cố định (fixture)**: dữ liệu phải đủ đa dạng để mỗi giá trị tham số thực sự tạo khác biệt:
   M3 dựng 18 tài sản mỗi ca. Thiếu loại dữ liệu nào thì tham số tương ứng vô nghĩa, dù độ phủ cặp vẫn báo 100%.

### 7.2. Hiệu quả

| Mô hình | Vét cạn | 2-way | 3-way | Defect thật |
|---|---|---|---|---|
| M1 | 3.456 ca, 613 s | 18 ca, 5 s, **bắt D1** | 65 ca, 11 s, bắt D1 | D1 |
| M2 | 120 ca, 28 s | 16 ca, 5 s | 38 ca, 8 s | không có |
| M3 | 368.640 ca, ≈ 39 giờ (ước tính, không chạy) | 85 ca, 36 s, **bỏ sót D2** | 640 ca, 245 s, **bắt D2** | D2 |

- 2-way giảm số ca 192 lần (M1) đến 4.337 lần (M3) và vẫn tìm ra D1 như bộ vét cạn.
- Hai defect đều nằm trong vùng mà 5.105 test có sẵn của Snipe-IT đã đi qua nhưng không bắt được, vì test
  có sẵn kiểm từng tham số riêng lẻ. Đây là đúng loại lỗi kỹ thuật tổ hợp nhắm tới.
- D2 cho thấy giới hạn: 2-way phủ cặp gây lỗi 4 lần, nhưng lần nào cũng bị tham số thứ ba che (mục 3).
  Bộ ngẫu nhiên cùng 85 ca cũng bỏ sót.

### 7.3. Kết luận

**Khả thi**, với các điều kiện sau:

| Điều kiện | Snipe-IT |
|---|---|
| Chức năng có nhiều tham số rời rạc, ít phụ thuộc thứ tự | Có: form tạo tài sản, phân quyền checkout, bộ lọc danh sách, cài đặt FMCS |
| Viết được oracle từ đặc tả | Được, nhưng tốn công nhất (mục 7.1) |
| Chạy tự động, rẻ | 2-way cả 3 mô hình < 1 phút: chạy mỗi commit. 3-way ≈ 4,5 phút: chạy hằng đêm hoặc trước release |
| Tách giá trị không hợp lệ (`~`) để tránh masking | Bắt buộc. Thiếu bước này, M1 2-way chỉ có 2/18 ca đi tới luồng thành công |

Không phù hợp, hoặc phải kết hợp kỹ thuật khác:

- Luồng nhiều bước có trạng thái (checkout → checkin → audit): cần kiểm thử dựa trên trạng thái, pairwise chỉ chọn được giá trị cho từng bước.
- Giá trị liên tục và biên (giá 0,01; chuỗi 255 ký tự): cần phân tích giá trị biên để chọn giá trị đại diện trước khi đưa vào PICT.
- Hiệu năng, giao diện, cấu hình hạ tầng (sự cố Passport, race migrate): nằm ngoài mô hình.

Khuyến nghị cho đội QA: dùng 2-way làm bộ hồi quy nhanh, 3-way cho các chức năng rủi ro cao (phân quyền, lọc dữ liệu
theo công ty), và đo sức mạnh bộ test bằng mutation (mục 4) thay vì chỉ dựa vào độ phủ cặp 100%.
