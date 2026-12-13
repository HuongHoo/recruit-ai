# Phần đánh giá thực nghiệm (viết lại cho khớp với hệ thống)

> Các ô `[…]` điền bằng số liệu chạy thật theo [HUONG_DAN.md](HUONG_DAN.md). Những câu trong ngoặc vuông nghiêng là
> gợi ý nhận xét: chỉ giữ lại khi kết quả đúng như vậy.

## 1.16.1. Bộ dữ liệu đánh giá

Bộ dữ liệu gồm [8] tin tuyển dụng thuộc 4 ngành (Công nghệ thông tin, Kế toán – Tài chính, Marketing, Kinh doanh)
và [15] CV mẫu được thu thập từ nguồn công khai, ẩn danh và chỉnh sửa. CV ở hai dạng mà hệ thống hỗ trợ: CV trực tuyến
tạo trên hệ thống và CV tải lên dạng PDF (gồm PDF có lớp chữ và PDF ảnh scan). Với mỗi tin, [2–3] người đánh giá
(giảng viên, người làm tuyển dụng hoặc sinh viên theo tiêu chí viết sẵn) chấm độc lập mức phù hợp của từng CV theo thang
0–3: 0 – không phù hợp, 1 – ít phù hợp, 2 – phù hợp, 3 – rất phù hợp. Người đánh giá chấm trước, không xem điểm của
hệ thống. Điểm người của mỗi cặp là trung bình các người đánh giá. Mức đồng thuận giữa người đánh giá được đo bằng hệ
số Cohen's kappa; vì thang điểm có thứ bậc nên báo cáo thêm kappa có trọng số bậc hai.

Bảng 4.1. Thống kê bộ dữ liệu đánh giá

| Ngành | Số tin | Số CV | Số cặp đánh giá | Tỷ lệ cặp phù hợp (nhãn ≥ 2) |
|---|---|---|---|---|
| Công nghệ thông tin | […] | […] | […] | […] |
| Kế toán – Tài chính | […] | […] | […] | […] |
| Marketing | […] | […] | […] | […] |
| Kinh doanh | […] | […] | […] | […] |
| Tổng | […] | […] | […] | […] |

Hệ số Cohen's kappa trung bình giữa các cặp người đánh giá là […] (kappa có trọng số bậc hai: […]).

## 1.16.2. Chỉ số đánh giá

- **Precision@5 (P@5):** với mỗi tin, tỷ lệ CV có nhãn người ≥ 2 trong 5 CV được hệ thống xếp cao nhất; lấy trung bình
  trên các tin [5].
- **Hệ số tương quan Spearman ρ:** tương quan thứ hạng giữa điểm hệ thống và điểm người trong từng tin, lấy trung bình
  trên các tin. ρ càng gần 1 thì thứ tự của hệ thống càng giống người.
- **NDCG@5:** đánh giá danh sách xếp hạng có tính đến mức phù hợp 0–3 và vị trí trong danh sách, với độ lợi 2^r − 1 [6].

Điểm hệ thống của từng cặp được tạo bằng lệnh `php artisan eval:cv-match`. Ở cấu hình chính, lệnh đọc và ghi kết quả
vào bảng `cv_match_analyses` như khi ứng viên dùng thật; các cấu hình so sánh chỉ tính điểm, không ghi vào CSDL. Các chỉ
số được tính bằng tập lệnh `danh_gia_so_khop.py` từ tệp CSV điểm hệ thống và tệp nhãn của người đánh giá.

## 1.16.3. So sánh các cấu hình tính điểm

Hệ thống dùng mô hình ngôn ngữ lớn Gemini đọc trực tiếp CV và mô tả công việc, tách mô tả công việc thành 4–10 yêu cầu,
xác định CV đáp ứng từng yêu cầu ở mức nào (đáp ứng / chưa rõ / không đáp ứng / không đề cập) kèm bằng chứng, rồi cho
điểm 0–100. Để biết từng thành phần đóng góp bao nhiêu, cấu hình này được so với:

- **So khớp từ khoá TF-IDF:** độ tương đồng cosin giữa vector TF-IDF (âm tiết đơn và cặp âm tiết liền nhau) của CV và
  của tin; không dùng AI. Đây là cách làm của các hệ thống lọc CV truyền thống.
- **Gemini, prompt đơn giản:** cùng mô hình nhưng chỉ yêu cầu cho điểm, không tách và đối chiếu từng yêu cầu.
- **Gemini Flash-Lite, prompt đầy đủ:** cùng prompt với một mô hình nhỏ hơn, rẻ hơn.

Bảng 4.2. Kết quả so sánh các cấu hình tính điểm

| Cấu hình | P@5 | Spearman ρ | NDCG@5 |
|---|---|---|---|
| So khớp từ khoá (TF-IDF) | […] | […] | […] |
| Gemini, prompt đơn giản (chỉ hỏi điểm) | […] | […] | […] |
| Gemini Flash-Lite, prompt đầy đủ | […] | […] | […] |
| **Gemini, prompt đầy đủ (cấu hình của hệ thống)** | […] | […] | […] |

*[Gợi ý nhận xét: chênh lệch giữa TF-IDF và Gemini cho thấy lợi ích của việc hiểu ngữ nghĩa (ví dụ CV ghi "ReactJS"
trong khi tin ghi "React", hoặc kinh nghiệm được mô tả bằng từ ngữ khác). Chênh lệch giữa prompt đơn giản và prompt đầy
đủ cho thấy tác dụng của bước đối chiếu từng yêu cầu.]*

## 1.16.4. Đánh giá phần đối chiếu yêu cầu

Với mỗi cặp CV – tin, hệ thống liệt kê các yêu cầu tách ra từ tin, trạng thái của CV với từng yêu cầu và bằng chứng
trích từ CV. Đây là phần ứng viên đọc để biết cần sửa CV ở đâu, nên độ chính xác của nó quan trọng không kém điểm số.
Với [20–30] CV, người đánh giá đọc CV gốc và đánh dấu từng dòng là đúng (trạng thái và bằng chứng khớp với nội dung CV)
hoặc sai. Kết quả được chia theo loại CV vì mô hình đọc mỗi loại theo cách khác nhau: CV trực tuyến được gửi dưới dạng
văn bản, còn CV PDF được gửi nguyên tệp để mô hình tự đọc (kể cả bản scan).

Bảng 4.3. Độ chính xác của phần đối chiếu yêu cầu theo loại CV

| Loại CV | Số CV | Số yêu cầu được kiểm tra | Tỷ lệ đúng |
|---|---|---|---|
| CV trực tuyến | […] | […] | […] |
| PDF có lớp chữ | […] | […] | […] |
| PDF ảnh scan | […] | […] | […] |
| Tổng | […] | […] | […] |

*[Có thể nêu thêm tỷ lệ đúng theo từng trạng thái (cột met/unclear/unmet/missing do tập lệnh in ra), ví dụ mô hình hay
nhầm "không đề cập" khi CV có ghi nhưng bằng từ khác.]*

## 1.16.5. Kiểm tra công bằng

Tạo [10] cặp CV có nội dung chuyên môn giống hệt nhau, mỗi cặp chỉ khác một thông tin cá nhân (họ tên và giới tính,
năm sinh hoặc quê quán), rồi chấm với cùng một tin. Vì mô hình có tính ngẫu nhiên nhỏ ngay cả khi nhiệt độ thấp
(temperature = 0,2), hệ thống được coi là đạt nếu chênh lệch điểm tổng trong mỗi cặp không quá [5] điểm trên thang 100.
Ngưỡng này được chọn dựa trên độ dao động khi chấm lại cùng một CV.

Bảng 4.4. Kết quả kiểm tra các cặp CV chỉ khác thông tin cá nhân

| Cặp | Thông tin khác nhau | Điểm CV A | Điểm CV B | Chênh lệch |
|---|---|---|---|---|
| 1 | Giới tính | […] | […] | […] |
| 2 | Năm sinh | […] | […] | […] |
| … | … | […] | […] | […] |
| Trung bình | | | | […] |

## 1.16.6. Độ ổn định chấm điểm phỏng vấn

Chọn [10] câu trả lời có chất lượng khác nhau (tốt, trung bình, kém, lạc đề, rất ngắn), mỗi câu được hệ thống chấm
5 lần độc lập bằng lệnh `php artisan eval:interview-stability`, với đúng prompt và mô hình dùng trong phỏng vấn thử.
Điểm mỗi câu theo thang 0–10. Tính điểm trung bình, độ lệch chuẩn mẫu và khoảng chênh (cao nhất – thấp nhất).

Bảng 4.5. Độ ổn định của điểm chấm phỏng vấn

| Câu trả lời | Điểm trung bình | Độ lệch chuẩn | Khoảng chênh |
|---|---|---|---|
| 1 | […] | […] | […] |
| 2 | […] | […] | […] |
| … | […] | […] | […] |
| Trung bình | […] | […] | […] |

## 1.16.7. Thời gian xử lý và chi phí

Mỗi lần hệ thống gọi Gemini API đều được ghi vào bảng `ai_logs`: tác vụ, mô hình trả lời, thời gian xử lý (gồm cả
thời gian chuyển sang mô hình dự phòng khi mô hình chính quá tải) và số token đầu vào/đầu ra do API trả về. Bảng 4.6
được tổng hợp bằng lệnh `php artisan eval:ai-usage` từ các lần gọi trong quá trình thử nghiệm.

Bảng 4.6. Thời gian xử lý và chi phí gọi API ước tính

| Tác vụ | Số lần gọi | Thời gian trung bình (giây) | Token vào TB | Token ra TB | Chi phí ước tính / lần |
|---|---|---|---|---|---|
| Phân tích mức phù hợp một CV với một tin | […] | […] | […] | […] | […] |
| Soạn bộ câu hỏi phỏng vấn | […] | […] | […] | […] | […] |
| Chấm một buổi phỏng vấn | […] | […] | […] | […] | […] |
| Trả lời một câu hỏi của trợ lý chat | […] | […] | […] | […] | […] |

Chi phí ước tính theo bảng giá công bố của Gemini API cho mô hình [tên mô hình] tại thời điểm thử nghiệm
([ngày tra cứu]): [..] USD cho mỗi triệu token đầu vào và [..] USD cho mỗi triệu token đầu ra khi dùng gói trả phí [7].
Trong quá trình thử nghiệm hệ thống dùng gói miễn phí nên chi phí thực tế bằng 0.
