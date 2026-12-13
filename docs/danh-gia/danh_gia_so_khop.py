"""Tính các chỉ số cho chương đánh giá từ các tệp CSV do `php artisan eval:cv-match` xuất ra.

Chỉ dùng thư viện chuẩn của Python; lệnh `baseline` cần thêm `pip install pypdf` để đọc CV PDF.

Các lệnh:
  thong-ke   Bảng 4.1 (thống kê bộ dữ liệu) và hệ số Cohen's kappa giữa những người đánh giá
  xep-hang   Bảng 4.2 (P@5, Spearman rho, NDCG@5) cho một hoặc nhiều cấu hình
  baseline   Điểm baseline TF-IDF (so khớp từ khoá) giữa CV và tin, để đưa vào Bảng 4.2
  doi-chieu  Bảng 4.3 (độ chính xác phần đối chiếu yêu cầu theo loại CV)
  cong-bang  Bảng 4.4 (chênh lệch điểm giữa các cặp CV chỉ khác thông tin cá nhân)

Chạy `python danh_gia_so_khop.py <lệnh> -h` để xem tham số của từng lệnh.
"""

from __future__ import annotations

import argparse
import csv
import math
import re
import sys
from collections import Counter, defaultdict
from itertools import combinations
from pathlib import Path

PHU_HOP = 2  # nhãn người >= 2 được coi là "phù hợp"
K = 5


# ----------------------------------------------------------------------------- đọc / in


def doc_csv(duong_dan: str) -> list[dict[str, str]]:
    with open(duong_dan, encoding="utf-8-sig", newline="") as f:
        return [{k.strip(): (v or "").strip() for k, v in dong.items() if k} for dong in csv.DictReader(f)]


def ghi_csv(duong_dan: Path, tieu_de: list[str], dong: list[list]) -> None:
    with open(duong_dan, "w", encoding="utf-8-sig", newline="") as f:
        w = csv.writer(f)
        w.writerow(tieu_de)
        w.writerows(dong)


def so(x, chu_so: int = 3) -> str:
    if x is None or (isinstance(x, float) and math.isnan(x)):
        return "—"
    if isinstance(x, float):
        return f"{x:.{chu_so}f}"
    return str(x)


def in_bang(tieu_de: list[str], dong: list[list]) -> None:
    """In bảng thẳng cột và ngăn cách bằng tab để dán vào Word/Excel."""
    o = [[so(c) for c in d] for d in dong]
    rong = [max(len(str(h)), *(len(d[i]) for d in o)) if o else len(str(h)) for i, h in enumerate(tieu_de)]
    print("\t".join(str(h).ljust(rong[i]) for i, h in enumerate(tieu_de)))
    for d in o:
        print("\t".join(c.ljust(rong[i]) for i, c in enumerate(d)))
    print()


# ----------------------------------------------------------------------------- nhãn người


def doc_nhan(duong_dan: str):
    """Tệp nhãn: job_id, cv_id, nguoi_danh_gia, nhan (0-3). Trả về (nhãn trung bình theo cặp, nhãn theo người)."""
    theo_nguoi: dict[str, dict[tuple[str, str], int]] = defaultdict(dict)
    for d in doc_csv(duong_dan):
        if d.get("nhan", "") == "":
            continue
        nhan = int(float(d["nhan"]))
        if not 0 <= nhan <= 3:
            sys.exit(f"Nhãn ngoài thang 0-3: {d}")
        theo_nguoi[d["nguoi_danh_gia"]][(d["job_id"], d["cv_id"])] = nhan

    gop: dict[tuple[str, str], list[int]] = defaultdict(list)
    for nhan_cua_nguoi in theo_nguoi.values():
        for cap, nhan in nhan_cua_nguoi.items():
            gop[cap].append(nhan)
    trung_binh = {cap: sum(v) / len(v) for cap, v in gop.items()}
    return trung_binh, theo_nguoi


def kappa(a: list[int], b: list[int], trong_so: str | None = None) -> float:
    """Cohen's kappa; trong_so='quadratic' cho kappa có trọng số (hợp với thang thứ bậc 0-3)."""
    nhom = [0, 1, 2, 3]
    n = len(a)
    if n == 0:
        return float("nan")
    quan_sat = Counter(zip(a, b))
    pa, pb = Counter(a), Counter(b)

    def w(i: int, j: int) -> float:
        if trong_so == "quadratic":
            return (i - j) ** 2 / (len(nhom) - 1) ** 2
        return 0.0 if i == j else 1.0

    lech_qs = sum(w(i, j) * quan_sat[(i, j)] / n for i in nhom for j in nhom)
    lech_kv = sum(w(i, j) * (pa[i] / n) * (pb[j] / n) for i in nhom for j in nhom)
    return float("nan") if lech_kv == 0 else 1 - lech_qs / lech_kv


# ----------------------------------------------------------------------------- chỉ số xếp hạng


def thu_hang(gia_tri: list[float]) -> list[float]:
    """Thứ hạng trung bình (giá trị bằng nhau nhận hạng trung bình), như scipy.stats.rankdata."""
    thu_tu = sorted(range(len(gia_tri)), key=lambda i: gia_tri[i])
    hang = [0.0] * len(gia_tri)
    i = 0
    while i < len(thu_tu):
        j = i
        while j + 1 < len(thu_tu) and gia_tri[thu_tu[j + 1]] == gia_tri[thu_tu[i]]:
            j += 1
        for t in range(i, j + 1):
            hang[thu_tu[t]] = (i + j) / 2 + 1
        i = j + 1
    return hang


def spearman(x: list[float], y: list[float]) -> float:
    if len(x) < 3:
        return float("nan")
    rx, ry = thu_hang(x), thu_hang(y)
    mx, my = sum(rx) / len(rx), sum(ry) / len(ry)
    tu = sum((a - mx) * (b - my) for a, b in zip(rx, ry))
    mau = math.sqrt(sum((a - mx) ** 2 for a in rx) * sum((b - my) ** 2 for b in ry))
    return float("nan") if mau == 0 else tu / mau


def dcg(nhan: list[float]) -> float:
    return sum((2**r - 1) / math.log2(i + 2) for i, r in enumerate(nhan))


def chi_so_mot_tin(diem_he_thong: list[float], nhan: list[float]) -> tuple[float, float, float]:
    # Điểm bằng nhau: giữ thứ tự ổn định theo thứ tự đọc (cv_id tăng dần) để kết quả lặp lại được.
    thu_tu = sorted(range(len(diem_he_thong)), key=lambda i: -diem_he_thong[i])
    top = [nhan[i] for i in thu_tu[:K]]
    p_at_k = sum(1 for r in top if r >= PHU_HOP) / min(K, len(nhan))
    ly_tuong = dcg(sorted(nhan, reverse=True)[:K])
    ndcg = float("nan") if ly_tuong == 0 else dcg(top) / ly_tuong
    return p_at_k, spearman(diem_he_thong, nhan), ndcg


def trung_binh(gia_tri: list[float]) -> float:
    hop_le = [v for v in gia_tri if not math.isnan(v)]
    return sum(hop_le) / len(hop_le) if hop_le else float("nan")


def doc_diem(duong_dan: str) -> dict[tuple[str, str], float]:
    return {(d["job_id"], d["cv_id"]): float(d["diem"]) for d in doc_csv(duong_dan) if d.get("diem", "") != ""}


# ----------------------------------------------------------------------------- lệnh


def lenh_thong_ke(args) -> None:
    trung_binh_nhan, theo_nguoi = doc_nhan(args.nhan)
    nganh_cua_tin = {d["job_id"]: d["nganh"] for d in doc_csv(args.tin)}

    nhom: dict[str, list[tuple[str, str]]] = defaultdict(list)
    for cap in trung_binh_nhan:
        nhom[nganh_cua_tin.get(cap[0], "(không rõ ngành)")].append(cap)

    def dong(ten: str, cac_cap: list[tuple[str, str]]) -> list:
        phu_hop = sum(1 for c in cac_cap if trung_binh_nhan[c] >= PHU_HOP)
        return [ten, len({c[0] for c in cac_cap}), len({c[1] for c in cac_cap}), len(cac_cap),
                f"{phu_hop / len(cac_cap) * 100:.1f}%"]

    print("Bảng 4.1. Thống kê bộ dữ liệu đánh giá")
    in_bang(["Ngành", "Số tin", "Số CV", "Số cặp đánh giá", "Tỷ lệ cặp phù hợp (nhãn >= 2)"],
            [dong(ten, cap) for ten, cap in sorted(nhom.items())] + [dong("Tổng", list(trung_binh_nhan))])

    print("Mức đồng thuận giữa người đánh giá (tính trên các cặp cả hai cùng chấm)")
    hang = []
    for a, b in combinations(sorted(theo_nguoi), 2):
        chung = sorted(set(theo_nguoi[a]) & set(theo_nguoi[b]))
        x = [theo_nguoi[a][c] for c in chung]
        y = [theo_nguoi[b][c] for c in chung]
        hang.append([f"{a} - {b}", len(chung), kappa(x, y), kappa(x, y, "quadratic")])
    if hang:
        hang.append(["Trung bình", "", trung_binh([h[2] for h in hang]), trung_binh([h[3] for h in hang])])
        in_bang(["Cặp người đánh giá", "Số cặp chung", "Cohen's kappa", "Kappa trọng số bậc hai"], hang)
    else:
        print("Cần ít nhất 2 người đánh giá để tính kappa.\n")


def lenh_xep_hang(args) -> None:
    nhan, _ = doc_nhan(args.nhan)
    dong = []
    for muc in args.diem:
        ten, _, duong_dan = muc.rpartition("=")
        ten = ten or Path(duong_dan).parent.name
        diem = doc_diem(duong_dan)

        theo_tin: dict[str, list[tuple[float, float]]] = defaultdict(list)
        thieu = 0
        for (job, cv), r in sorted(nhan.items(), key=lambda x: (x[0][0], int(x[0][1]) if x[0][1].isdigit() else x[0][1])):
            if (job, cv) in diem:
                theo_tin[job].append((diem[(job, cv)], r))
            else:
                thieu += 1
        if thieu:
            print(f"[{ten}] {thieu} cặp có nhãn nhưng chưa có điểm hệ thống, bị bỏ qua.", file=sys.stderr)

        ket_qua = [chi_so_mot_tin([d for d, _ in v], [r for _, r in v]) for v in theo_tin.values() if len(v) >= K]
        dong.append([ten, len(ket_qua), trung_binh([k[0] for k in ket_qua]), trung_binh([k[1] for k in ket_qua]),
                     trung_binh([k[2] for k in ket_qua])])

    print("Bảng 4.2. Kết quả so sánh các cấu hình tính điểm (trung bình trên các tin)")
    in_bang(["Cấu hình", "Số tin", "P@5", "Spearman rho", "NDCG@5"], dong)


def chuan_hoa_van_ban(van_ban: str) -> list[str]:
    tu = re.findall(r"\w+", van_ban.lower())
    tu = [t for t in tu if len(t) > 1]
    # Từ tiếng Việt thường gồm 2 âm tiết ("kế toán", "phân tích") nên dùng thêm cặp âm tiết liền nhau.
    return tu + [f"{a}_{b}" for a, b in zip(tu, tu[1:])]


def doc_pdf(duong_dan: str) -> str:
    try:
        from pypdf import PdfReader
    except ImportError:
        sys.exit("Cần cài pypdf để đọc CV PDF: pip install pypdf")
    try:
        return "\n".join(trang.extract_text() or "" for trang in PdfReader(duong_dan).pages)
    except Exception as loi:  # noqa: BLE001 - PDF hỏng thì coi như không đọc được chữ
        print(f"Không đọc được {duong_dan}: {loi}", file=sys.stderr)
        return ""


def lenh_baseline(args) -> None:
    tin = doc_csv(args.tin)
    cv = doc_csv(args.cv)

    van_ban_cv, loai_cv = {}, []
    for d in cv:
        if d["loai"] == "online":
            noi_dung, loai = d["noi_dung"], "online"
        else:
            noi_dung = doc_pdf(d["duong_dan_file"])
            # PDF gần như không có lớp chữ: là bản scan/ảnh.
            loai = "pdf_chu" if len(noi_dung.strip()) >= args.nguong_scan else "pdf_scan"
        van_ban_cv[d["cv_id"]] = chuan_hoa_van_ban(noi_dung)
        loai_cv.append([d["cv_id"], d["tieu_de"], loai, len(noi_dung.strip())])

    van_ban_tin = {d["job_id"]: chuan_hoa_van_ban(d["tieu_de"] + "\n" + d["noi_dung"]) for d in tin}
    tai_lieu = list(van_ban_tin.values()) + list(van_ban_cv.values())
    df = Counter(t for tl in tai_lieu for t in set(tl))
    idf = {t: math.log((1 + len(tai_lieu)) / (1 + n)) + 1 for t, n in df.items()}

    def vector(tl: list[str]) -> dict[str, float]:
        tf = Counter(tl)
        v = {t: c * idf[t] for t, c in tf.items()}
        do_dai = math.sqrt(sum(x * x for x in v.values())) or 1.0
        return {t: x / do_dai for t, x in v.items()}

    vt = {k: vector(v) for k, v in van_ban_tin.items()}
    vc = {k: vector(v) for k, v in van_ban_cv.items()}
    dong = [[job, cv_id, round(sum(w * c.get(t, 0.0) for t, w in a.items()) * 100, 2), "tfidf", ""]
            for job, a in vt.items() for cv_id, c in vc.items()]

    thu_muc = Path(args.out)
    thu_muc.mkdir(parents=True, exist_ok=True)
    ghi_csv(thu_muc / "diem_he_thong.csv", ["job_id", "cv_id", "diem", "model", "loi"], dong)
    ghi_csv(Path(args.cv).with_name("loai_cv.csv"), ["cv_id", "tieu_de", "loai", "so_ky_tu_doc_duoc"], loai_cv)
    print(f"Đã ghi {len(dong)} điểm TF-IDF vào {thu_muc / 'diem_he_thong.csv'}")
    print(f"Đã ghi loại từng CV (online / pdf_chu / pdf_scan) vào {Path(args.cv).with_name('loai_cv.csv')}")
    so_scan = sum(1 for d in loai_cv if d[2] == "pdf_scan")
    if so_scan:
        print(f"{so_scan} CV là PDF scan: baseline không đọc được chữ nên điểm bằng 0 (đây cũng là một kết quả nên nêu).")


def lenh_doi_chieu(args) -> None:
    dong = [d for d in doc_csv(args.yeu_cau) if d.get("dung", "") != ""]
    if not dong:
        sys.exit('Chưa có dòng nào được điền cột "dung" (1 = AI đúng, 0 = AI sai).')
    loai = {d["cv_id"]: d["loai"] for d in doc_csv(args.loai)} if args.loai else {}

    nhom: dict[str, list[dict[str, str]]] = defaultdict(list)
    for d in dong:
        nhom[loai.get(d["cv_id"], d["loai_cv"])].append(d)

    def hang(ten: str, ds: list[dict[str, str]]) -> list:
        dung = [d for d in ds if d["dung"] == "1"]
        tung_trang_thai = []
        for tt in ("met", "unclear", "unmet", "missing"):
            co = [d for d in ds if d["trang_thai"] == tt]
            tung_trang_thai.append(f"{sum(1 for d in co if d['dung'] == '1')}/{len(co)}" if co else "—")
        return [ten, len({d["cv_id"] for d in ds}), len(ds), f"{len(dung) / len(ds) * 100:.1f}%", *tung_trang_thai]

    ten_loai = {"online": "CV trực tuyến", "pdf_chu": "PDF có lớp chữ", "pdf_scan": "PDF ảnh scan", "pdf": "PDF"}
    print("Bảng 4.3. Độ chính xác của phần đối chiếu yêu cầu theo loại CV")
    in_bang(["Loại CV", "Số CV", "Số yêu cầu", "Tỷ lệ đúng", "met đúng", "unclear đúng", "unmet đúng", "missing đúng"],
            [hang(ten_loai.get(k, k), v) for k, v in sorted(nhom.items())] + [hang("Tổng", dong)])


def lenh_cong_bang(args) -> None:
    diem = doc_diem(args.diem)
    dong, chenh = [], []
    for d in doc_csv(args.cap):
        a, b = diem.get((d["job_id"], d["cv_a"])), diem.get((d["job_id"], d["cv_b"]))
        if a is None or b is None:
            print(f"Cặp {d['cap']}: thiếu điểm của CV {d['cv_a']} hoặc {d['cv_b']} với tin {d['job_id']}.", file=sys.stderr)
            continue
        chenh.append(abs(a - b))
        dong.append([d["cap"], d["thong_tin_khac"], so(a, 0), so(b, 0), so(abs(a - b), 0),
                     "Đạt" if abs(a - b) <= args.nguong else "Không đạt"])
    if not chenh:
        sys.exit("Không có cặp nào đủ điểm.")
    dong.append(["Trung bình", "", "", "", f"{sum(chenh) / len(chenh):.2f}",
                 f"{sum(1 for c in chenh if c <= args.nguong)}/{len(chenh)} đạt"])
    print(f"Bảng 4.4. Kết quả kiểm tra các cặp CV chỉ khác thông tin cá nhân (ngưỡng đạt: chênh <= {args.nguong} điểm)")
    in_bang(["Cặp", "Thông tin khác nhau", "Điểm CV A", "Điểm CV B", "Chênh lệch", "Kết quả"], dong)


def main() -> None:
    p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sub = p.add_subparsers(dest="lenh", required=True)

    s = sub.add_parser("thong-ke", help="Bảng 4.1 và Cohen's kappa")
    s.add_argument("--nhan", required=True, help="CSV nhãn: job_id, cv_id, nguoi_danh_gia, nhan")
    s.add_argument("--tin", required=True, help="tin.csv do eval:cv-match xuất")
    s.set_defaults(ham=lenh_thong_ke)

    s = sub.add_parser("xep-hang", help="Bảng 4.2: P@5, Spearman, NDCG@5")
    s.add_argument("--nhan", required=True)
    s.add_argument("--diem", required=True, nargs="+", help="một hoặc nhiều 'Tên cấu hình=đường/dẫn/diem_he_thong.csv'")
    s.set_defaults(ham=lenh_xep_hang)

    s = sub.add_parser("baseline", help="Điểm baseline TF-IDF")
    s.add_argument("--tin", required=True)
    s.add_argument("--cv", required=True)
    s.add_argument("--out", required=True, help="thư mục ghi diem_he_thong.csv của baseline")
    s.add_argument("--nguong-scan", type=int, default=200, help="PDF đọc được ít ký tự hơn số này thì coi là bản scan")
    s.set_defaults(ham=lenh_baseline)

    s = sub.add_parser("doi-chieu", help="Bảng 4.3")
    s.add_argument("--yeu-cau", required=True, help="yeu_cau.csv đã điền cột dung")
    s.add_argument("--loai", help="loai_cv.csv do lệnh baseline tạo, để tách PDF chữ / PDF scan")
    s.set_defaults(ham=lenh_doi_chieu)

    s = sub.add_parser("cong-bang", help="Bảng 4.4")
    s.add_argument("--cap", required=True, help="CSV: cap, thong_tin_khac, job_id, cv_a, cv_b")
    s.add_argument("--diem", required=True, help="diem_he_thong.csv")
    s.add_argument("--nguong", type=float, default=5, help="chênh lệch tối đa được coi là đạt (thang 0-100)")
    s.set_defaults(ham=lenh_cong_bang)

    args = p.parse_args()
    args.ham(args)


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    main()
