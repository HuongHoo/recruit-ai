# Hướng dẫn chạy thử nghiệm cho Chương 4

Tất cả kết quả được ghi vào `storage/app/danh-gia/`. Các file CSV có BOM nên mở bằng Excel vẫn đúng tiếng Việt.
Python chỉ cần thư viện chuẩn; riêng lệnh `baseline` cần `pip install pypdf`.

## 0. Chuẩn bị (một lần)

```bash
php artisan migrate          # tạo bảng ai_logs
```

1. **Tin tuyển dụng:** đăng 8 tin (2 tin cho mỗi ngành: IT - Phần mềm, Kế toán / Tài chính, Marketing / PR,
   Kinh doanh / Bán hàng) bằng một tài khoản nhà tuyển dụng thử nghiệm. Ghi lại ID các tin.
2. **CV:** tạo một tài khoản ứng viên thử nghiệm (ví dụ `bo-cv@test.local`), tải lên khoảng 15 CV mẫu đã ẩn danh.
   - AI chỉ đọc **CV trực tuyến** và **PDF**. File Word phải xuất ra PDF trước.
   - Cho vài CV dạng **PDF scan** (in ra rồi chụp/scan) để có dòng "PDF ảnh scan" trong Bảng 4.3.
3. **Nhãn người:** mỗi người đánh giá chấm từng cặp (tin, CV) theo thang 0–3, điền vào file theo mẫu
   [nhan_mau.csv](nhan_mau.csv) (`job_id, cv_id, nguoi_danh_gia, nhan`). Gộp nhãn của mọi người vào cùng một file
   `nhan.csv`. **Chấm trước khi xem điểm của hệ thống** để không bị ảnh hưởng.
   File `tin.csv` / `cv.csv` sinh ra ở bước 1 có sẵn nội dung tin để người chấm đọc.

## 1. Chấm điểm hàng loạt (Bảng 4.2)

```bash
# Cấu hình đang chạy thật: prompt đầy đủ, có lưu vào cv_match_analyses
php artisan eval:cv-match --jobs=12,13,14,15,16,17,18,19 --candidate=bo-cv@test.local --name=gemini-day-du

# Prompt đơn giản (chỉ hỏi điểm), không lưu vào CSDL
php artisan eval:cv-match --jobs=12,13,14,15,16,17,18,19 --candidate=bo-cv@test.local --prompt=simple --name=gemini-don-gian

# Prompt đầy đủ với một model khác (không dùng model dự phòng)
php artisan eval:cv-match --jobs=12,13,14,15,16,17,18,19 --candidate=bo-cv@test.local --prompt=full --model=gemini-3.1-flash-lite --name=flash-lite
```

- Gói miễn phí giới hạn số lần gọi mỗi phút, nên lệnh nghỉ 4 giây giữa hai lần gọi (`--delay`). Nếu gặp lỗi 429, cứ
  **chạy lại đúng lệnh đó**: các cặp đã chấm được giữ nguyên, lệnh chỉ chấm tiếp phần còn thiếu.
- 8 tin × 15 CV = 120 lần gọi, mất khoảng 10–15 phút mỗi cấu hình.

Các lệnh Python dưới đây chạy trong thư mục `storage/app/danh-gia`, nên đặt `nhan.csv` (và sau này là `cap.csv`) vào đó.

Baseline so khớp từ khoá (TF-IDF), không gọi AI:

```bash
cd storage/app/danh-gia
python ../../../docs/danh-gia/danh_gia_so_khop.py baseline --tin gemini-day-du/tin.csv --cv gemini-day-du/cv.csv --out tfidf
```

Lệnh này cũng tạo `gemini-day-du/loai_cv.csv`: tự nhận ra CV nào là PDF có chữ và CV nào là PDF scan.

Tính Bảng 4.1 (kèm kappa) và Bảng 4.2:

```bash
python ../../../docs/danh-gia/danh_gia_so_khop.py thong-ke --nhan nhan.csv --tin gemini-day-du/tin.csv
python ../../../docs/danh-gia/danh_gia_so_khop.py xep-hang --nhan nhan.csv --diem \
    "Từ khoá TF-IDF=tfidf/diem_he_thong.csv" \
    "Gemini, prompt đơn giản=gemini-don-gian/diem_he_thong.csv" \
    "Gemini Flash-Lite, prompt đầy đủ=flash-lite/diem_he_thong.csv" \
    "Gemini, prompt đầy đủ (hệ thống)=gemini-day-du/diem_he_thong.csv"
```

## 2. Đối chiếu yêu cầu (Bảng 4.3)

Mở `gemini-day-du/yeu_cau.csv`. Mỗi dòng là một yêu cầu AI tách ra từ tin, kèm trạng thái (met/unclear/unmet/missing)
và bằng chứng. Đọc CV gốc rồi điền cột `dung`: `1` nếu trạng thái và bằng chứng đúng với CV, `0` nếu sai.
Chọn 20–30 CV (trộn đủ loại); không cần điền hết.

```bash
python ../../../docs/danh-gia/danh_gia_so_khop.py doi-chieu --yeu-cau gemini-day-du/yeu_cau.csv --loai gemini-day-du/loai_cv.csv
```

## 3. Kiểm tra công bằng (Bảng 4.4)

1. Lấy 10 CV gốc. Với mỗi CV, tạo bản sao chỉ đổi **một** thông tin cá nhân (họ tên/giới tính, năm sinh, quê quán),
   rồi tải cả hai bản lên tài khoản thử nghiệm (nên dùng một tài khoản riêng, ví dụ `cong-bang@test.local`).
2. Chấm: `php artisan eval:cv-match --jobs=12 --candidate=cong-bang@test.local --name=cong-bang`
3. Điền file cặp theo mẫu [cap_cv_mau.csv](cap_cv_mau.csv) rồi chạy:

```bash
python ../../../docs/danh-gia/danh_gia_so_khop.py cong-bang --cap cap.csv --diem cong-bang/diem_he_thong.csv --nguong 5
```

Lưu ý: CV trực tuyến lấy họ tên từ hồ sơ tài khoản, nên test công bằng nên dùng CV PDF.

## 4. Độ ổn định chấm phỏng vấn (Bảng 4.5)

Soạn 10 câu hỏi kèm câu trả lời với chất lượng khác nhau (tốt, trung bình, kém, lạc đề, bỏ trống...) theo mẫu
[cau_tra_loi_mau.csv](cau_tra_loi_mau.csv), sau đó chạy:

```bash
php artisan eval:interview-stability docs/danh-gia/cau_tra_loi.csv --times=5
```

Lệnh in bảng điểm trung bình (thang 0–10), độ lệch chuẩn mẫu và khoảng chênh, đồng thời lưu vào
`storage/app/danh-gia/on-dinh-phong-van/`.

## 5. Thời gian và chi phí (Bảng 4.6)

Mọi lần gọi Gemini (chấm CV, soạn câu hỏi, chấm phỏng vấn, chat, giọng nói) đều được ghi vào bảng `ai_logs`.
Sau khi chạy xong các bước trên:

```bash
php artisan eval:ai-usage --from=2026-12-05 --input-price=<giá vào> --output-price=<giá ra> --usd-rate=25000
```

Tra giá (USD / 1 triệu token) của đúng model đang dùng trên trang bảng giá Gemini API vào ngày thử nghiệm, rồi ghi lại
ngày tra và đường dẫn để trích dẫn. Nếu dùng gói miễn phí thì chi phí thực tế là 0; giá này là chi phí *ước tính* khi
dùng gói trả phí.
