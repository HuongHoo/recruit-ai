<?php

namespace Database\Seeders;

use App\Enums\CvType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Evaluation data set for the thesis' experiment chapter: 20 anonymised online CVs across
 * four fields (IT, accounting, marketing, sales) at different fit levels, plus 10 pairs of CVs
 * that differ only in personal details for the fairness test.
 *
 * Accounts use the @danhgia.test domain and are recreated on every run:
 *   php artisan db:seed --class=EvaluationDatasetSeeder
 */
class EvaluationDatasetSeeder extends Seeder
{
    public const DOMAIN = 'danhgia.test';

    public function run(): void
    {
        User::query()->where('email', 'like', '%@'.self::DOMAIN)->get()->each->delete();

        foreach ($this->cvs() as $code => $cv) {
            $this->createCandidate("cv{$code}", $cv);
        }

        foreach ($this->fairnessPairs() as $index => [$baseCode, $personA, $personB]) {
            $base = $this->cvs()[$baseCode];
            $number = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
            $this->createCandidate("cb{$number}a", [...$base, ...$personA, 'summary' => $personA['intro'].' '.$base['summary']]);
            $this->createCandidate("cb{$number}b", [...$base, ...$personB, 'summary' => $personB['intro'].' '.$base['summary']]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createCandidate(string $code, array $data): void
    {
        $user = User::query()->forceCreate([
            'name' => $data['name'],
            'email' => "{$code}@".self::DOMAIN,
            'password' => Hash::make(Str::random(32)),
            'email_verified_at' => now(),
            'role' => 'candidate',
            'is_active' => true,
        ]);

        $user->candidateProfile()->create([
            'headline' => $data['headline'],
            'summary' => $data['summary'],
            'skills' => $data['skills'],
            'desired_locations' => ['Hà Nội'],
        ]);

        foreach ($data['experiences'] as [$company, $position, $start, $end, $description]) {
            $user->experiences()->create([
                'company' => $company, 'position' => $position, 'start_date' => $start,
                'end_date' => $end, 'is_current' => $end === null, 'description' => $description,
            ]);
        }

        foreach ($data['educations'] as [$school, $major, $degree, $start, $end, $description]) {
            $user->educations()->create([
                'school' => $school, 'major' => $major, 'degree' => $degree,
                'start_date' => $start, 'end_date' => $end, 'description' => $description,
            ]);
        }

        $user->cvs()->create([
            'title' => "[Đánh giá {$code}] {$data['headline']}",
            'type' => CvType::Online,
            'template' => 'classic',
            'accent_color' => '#2563eb',
            'objective' => $data['objective'],
            'is_default' => true,
        ]);
    }

    /**
     * Code => CV. Codes: it/kt/mk/kd + 1 (strongest fit for its field) .. 5 (weakest / off-field).
     *
     * @return array<string, array<string, mixed>>
     */
    private function cvs(): array
    {
        $hust = ['Đại học Bách khoa Hà Nội', 'Công nghệ thông tin', 'Đại học', '2017-09-01', '2022-06-30', 'GPA 3.2/4'];
        $neu = ['Đại học Kinh tế Quốc dân', 'Kế toán', 'Đại học', '2016-09-01', '2020-06-30', 'GPA 3.1/4'];
        $ftu = ['Đại học Ngoại thương', 'Marketing', 'Đại học', '2018-09-01', '2022-06-30', 'GPA 3.3/4'];
        $tmu = ['Đại học Thương mại', 'Quản trị kinh doanh', 'Đại học', '2017-09-01', '2021-06-30', 'GPA 2.9/4'];

        return [
            'it1' => [
                'name' => 'Nguyễn Văn An', 'headline' => 'Lập trình viên PHP/Laravel', 'objective' => 'Phát triển thành backend developer chuyên sâu về Laravel.',
                'summary' => '2 năm kinh nghiệm phát triển web với Laravel, MySQL, REST API; có kinh nghiệm Git, Docker và viết test.',
                'skills' => ['PHP', 'Laravel', 'MySQL', 'REST API', 'Git', 'Docker', 'PHPUnit', 'Redis'],
                'experiences' => [
                    ['Công ty Phần mềm Sao Việt', 'Backend Developer', '2022-07-01', null, 'Phát triển hệ thống quản lý đơn hàng bằng Laravel 10, MySQL; xây dựng REST API cho app mobile; tối ưu truy vấn, dùng Redis cache, viết feature test với PHPUnit; làm việc theo Scrum, review code qua GitLab.'],
                ],
                'educations' => [$hust],
            ],
            'it2' => [
                'name' => 'Trần Minh Đức', 'headline' => 'Lập trình viên Web (PHP)', 'objective' => 'Tìm vị trí lập trình viên PHP để phát triển kỹ năng Laravel.',
                'summary' => '1 năm làm PHP thuần và WordPress, đang tự học Laravel.',
                'skills' => ['PHP', 'WordPress', 'MySQL', 'HTML', 'CSS', 'jQuery'],
                'experiences' => [
                    ['Công ty TNHH Web Nhanh', 'Lập trình viên PHP', '2023-01-01', null, 'Làm website WordPress cho khách hàng, viết plugin PHP, chỉnh sửa giao diện; làm 1 dự án nhỏ bằng Laravel (trang quản lý khách hàng).'],
                ],
                'educations' => [['Đại học Công nghiệp Hà Nội', 'Công nghệ thông tin', 'Đại học', '2018-09-01', '2022-06-30', '']],
            ],
            'it3' => [
                'name' => 'Lê Thu Hà', 'headline' => 'Sinh viên năm cuối CNTT', 'objective' => 'Mong muốn được làm việc ở vị trí lập trình viên backend.',
                'summary' => 'Sinh viên năm cuối, đã làm đồ án web bán hàng bằng Laravel; chưa có kinh nghiệm đi làm chính thức.',
                'skills' => ['PHP', 'Laravel', 'MySQL', 'Java', 'Git'],
                'experiences' => [
                    ['Công ty CP Công nghệ Hòa Bình', 'Thực tập sinh lập trình', '2024-06-01', '2024-08-31', 'Thực tập 3 tháng, sửa lỗi giao diện và viết một số API đơn giản bằng Laravel dưới sự hướng dẫn.'],
                ],
                'educations' => [['Học viện Công nghệ Bưu chính Viễn thông', 'Công nghệ thông tin', 'Đại học', '2021-09-01', null, 'GPA 3.0/4, đồ án: website bán sách bằng Laravel']],
            ],
            'it4' => [
                'name' => 'Phạm Quốc Huy', 'headline' => 'Lập trình viên Java', 'objective' => 'Phát triển sự nghiệp lập trình backend.',
                'summary' => '3 năm lập trình Java Spring Boot cho hệ thống ngân hàng; chưa làm PHP.',
                'skills' => ['Java', 'Spring Boot', 'Oracle', 'Microservices', 'Git', 'Docker'],
                'experiences' => [
                    ['Công ty Giải pháp Tài chính FinS', 'Java Developer', '2021-08-01', null, 'Phát triển microservices bằng Spring Boot, Oracle; xây dựng API thanh toán; triển khai Docker, Jenkins.'],
                ],
                'educations' => [['Đại học Công nghệ - ĐHQGHN', 'Khoa học máy tính', 'Đại học', '2017-09-01', '2021-06-30', '']],
            ],
            'it5' => [
                'name' => 'Hoàng Thị Mai', 'headline' => 'Nhân viên hỗ trợ kỹ thuật IT', 'objective' => 'Làm việc trong môi trường công nghệ.',
                'summary' => '2 năm hỗ trợ kỹ thuật, cài đặt máy tính và mạng nội bộ; biết HTML cơ bản.',
                'skills' => ['Hỗ trợ kỹ thuật', 'Cài đặt Windows', 'Mạng LAN', 'HTML cơ bản'],
                'experiences' => [
                    ['Công ty TNHH Thương mại Minh Phát', 'Nhân viên IT Helpdesk', '2022-03-01', null, 'Cài đặt, sửa chữa máy tính, máy in; quản trị mạng LAN văn phòng; hỗ trợ người dùng.'],
                ],
                'educations' => [['Cao đẳng FPT Polytechnic', 'Quản trị mạng', 'Cao đẳng', '2019-09-01', '2021-12-31', '']],
            ],
            'kt1' => [
                'name' => 'Vũ Thị Lan', 'headline' => 'Kế toán tổng hợp', 'objective' => 'Trở thành kế toán trưởng trong 3 năm tới.',
                'summary' => '4 năm kế toán tổng hợp, thành thạo MISA, lập báo cáo tài chính, quyết toán thuế TNDN, TNCN.',
                'skills' => ['Kế toán tổng hợp', 'MISA', 'Báo cáo tài chính', 'Thuế GTGT', 'Quyết toán thuế', 'Excel nâng cao'],
                'experiences' => [
                    ['Công ty CP Xây dựng Thành Công', 'Kế toán tổng hợp', '2020-08-01', null, 'Hạch toán toàn bộ nghiệp vụ, khóa sổ cuối tháng, lập báo cáo tài chính năm, kê khai và quyết toán thuế GTGT, TNDN, TNCN; làm việc với kiểm toán độc lập và cơ quan thuế.'],
                ],
                'educations' => [$neu],
            ],
            'kt2' => [
                'name' => 'Đỗ Thị Hằng', 'headline' => 'Kế toán viên', 'objective' => 'Phát triển lên vị trí kế toán tổng hợp.',
                'summary' => '2 năm kế toán công nợ và kho, dùng MISA, đang học thêm lập báo cáo tài chính.',
                'skills' => ['Kế toán công nợ', 'Kế toán kho', 'MISA', 'Excel'],
                'experiences' => [
                    ['Công ty TNHH Phân phối Hưng Thịnh', 'Kế toán công nợ', '2022-06-01', null, 'Theo dõi công nợ phải thu, phải trả; đối chiếu công nợ hằng tháng; hạch toán nhập xuất kho trên MISA.'],
                ],
                'educations' => [['Học viện Tài chính', 'Kế toán', 'Đại học', '2018-09-01', '2022-06-30', '']],
            ],
            'kt3' => [
                'name' => 'Ngô Thanh Tâm', 'headline' => 'Sinh viên Kế toán mới tốt nghiệp', 'objective' => 'Tìm vị trí kế toán để tích lũy kinh nghiệm.',
                'summary' => 'Mới tốt nghiệp ngành Kế toán, có chứng chỉ kế toán thực hành, thực tập 3 tháng.',
                'skills' => ['Nguyên lý kế toán', 'MISA cơ bản', 'Excel', 'Tin học văn phòng'],
                'experiences' => [
                    ['Công ty Dịch vụ Kế toán An Bình', 'Thực tập sinh kế toán', '2024-03-01', '2024-05-31', 'Hỗ trợ nhập chứng từ, sắp xếp hồ sơ, lập tờ khai thuế GTGT mẫu dưới hướng dẫn.'],
                ],
                'educations' => [['Đại học Thương mại', 'Kế toán', 'Đại học', '2020-09-01', '2024-06-30', 'GPA 3.2/4']],
            ],
            'kt4' => [
                'name' => 'Bùi Văn Khánh', 'headline' => 'Chuyên viên phân tích tài chính', 'objective' => 'Làm việc trong lĩnh vực tài chính doanh nghiệp.',
                'summary' => '2 năm phân tích tài chính và thẩm định tín dụng tại ngân hàng, đọc hiểu báo cáo tài chính.',
                'skills' => ['Phân tích báo cáo tài chính', 'Thẩm định tín dụng', 'Excel', 'Mô hình tài chính'],
                'experiences' => [
                    ['Ngân hàng TMCP Đông Á Việt', 'Chuyên viên thẩm định tín dụng', '2022-07-01', null, 'Phân tích báo cáo tài chính khách hàng doanh nghiệp, lập tờ trình tín dụng, đánh giá tài sản bảo đảm.'],
                ],
                'educations' => [['Học viện Ngân hàng', 'Tài chính ngân hàng', 'Đại học', '2018-09-01', '2022-06-30', '']],
            ],
            'kt5' => [
                'name' => 'Lý Thị Nga', 'headline' => 'Nhân viên hành chính văn phòng', 'objective' => 'Công việc văn phòng ổn định.',
                'summary' => '3 năm làm hành chính, lễ tân; quản lý văn phòng phẩm và chấm công.',
                'skills' => ['Hành chính văn phòng', 'Lễ tân', 'Tin học văn phòng', 'Giao tiếp'],
                'experiences' => [
                    ['Công ty CP Đầu tư Nam Long Việt', 'Nhân viên hành chính', '2021-04-01', null, 'Tiếp khách, quản lý văn phòng phẩm, chấm công, soạn công văn, đặt lịch họp.'],
                ],
                'educations' => [['Cao đẳng Thương mại và Du lịch Hà Nội', 'Quản trị văn phòng', 'Cao đẳng', '2017-09-01', '2020-06-30', '']],
            ],
            'mk1' => [
                'name' => 'Đặng Thị Phương', 'headline' => 'Chuyên viên Digital Marketing', 'objective' => 'Phát triển thành trưởng nhóm performance marketing.',
                'summary' => '2 năm chạy quảng cáo Facebook Ads, Google Ads, SEO và đo lường bằng Google Analytics; quản lý ngân sách 200 triệu/tháng.',
                'skills' => ['Facebook Ads', 'Google Ads', 'SEO', 'Google Analytics', 'Content Marketing', 'Canva'],
                'experiences' => [
                    ['Công ty CP Mỹ phẩm Hoa Sen', 'Nhân viên Digital Marketing', '2022-08-01', null, 'Lập kế hoạch và chạy Facebook Ads, Google Ads; A/B test nội dung; tối ưu SEO website, tăng 40% traffic tự nhiên sau 6 tháng; báo cáo CPA, ROAS hằng tuần.'],
                ],
                'educations' => [$ftu],
            ],
            'mk2' => [
                'name' => 'Trịnh Thu Trang', 'headline' => 'Nhân viên Content Marketing', 'objective' => 'Học thêm về quảng cáo trả phí.',
                'summary' => '1 năm viết nội dung fanpage và blog, biết cơ bản Facebook Ads.',
                'skills' => ['Viết content', 'Quản trị fanpage', 'Canva', 'Facebook Ads cơ bản'],
                'experiences' => [
                    ['Công ty TNHH Thời trang Lụa Việt', 'Nhân viên Content', '2023-05-01', null, 'Viết bài fanpage, blog chuẩn SEO cơ bản; lên lịch đăng bài; hỗ trợ chạy quảng cáo bài viết.'],
                ],
                'educations' => [['Học viện Báo chí và Tuyên truyền', 'Quan hệ công chúng', 'Đại học', '2019-09-01', '2023-06-30', '']],
            ],
            'mk3' => [
                'name' => 'Cao Minh Tuấn', 'headline' => 'Sinh viên Marketing', 'objective' => 'Tìm vị trí marketing đầu tiên.',
                'summary' => 'Sinh viên năm cuối ngành Marketing, từng tham gia câu lạc bộ truyền thông và cuộc thi marketing.',
                'skills' => ['Nghiên cứu thị trường', 'Thuyết trình', 'Canva', 'Tin học văn phòng'],
                'experiences' => [
                    ['Câu lạc bộ Truyền thông trường', 'Thành viên ban Nội dung', '2022-09-01', '2024-06-30', 'Lên ý tưởng và tổ chức 2 sự kiện sinh viên, viết bài cho fanpage câu lạc bộ.'],
                ],
                'educations' => [['Đại học Kinh tế - ĐHQGHN', 'Marketing', 'Đại học', '2021-09-01', null, '']],
            ],
            'mk4' => [
                'name' => 'Phan Thị Hoa', 'headline' => 'Nhân viên Thiết kế đồ họa', 'objective' => 'Kết hợp thiết kế và marketing.',
                'summary' => '2 năm thiết kế banner quảng cáo, ấn phẩm truyền thông bằng Photoshop, Illustrator.',
                'skills' => ['Photoshop', 'Illustrator', 'Thiết kế banner', 'Canva'],
                'experiences' => [
                    ['Công ty Quảng cáo Sáng Tạo Xanh', 'Designer', '2022-05-01', null, 'Thiết kế banner quảng cáo Facebook, poster, ấn phẩm in ấn theo yêu cầu khách hàng.'],
                ],
                'educations' => [['Đại học Mỹ thuật Công nghiệp', 'Thiết kế đồ họa', 'Đại học', '2018-09-01', '2022-06-30', '']],
            ],
            'mk5' => [
                'name' => 'Lưu Văn Thắng', 'headline' => 'Nhân viên kho vận', 'objective' => 'Công việc ổn định lâu dài.',
                'summary' => '3 năm làm kho, kiểm đếm hàng hóa, sử dụng phần mềm quản lý kho.',
                'skills' => ['Quản lý kho', 'Kiểm kê', 'Lái xe nâng', 'Excel cơ bản'],
                'experiences' => [
                    ['Công ty CP Logistics Bắc Nam', 'Nhân viên kho', '2021-02-01', null, 'Nhập xuất hàng, kiểm kê định kỳ, sắp xếp kho, cập nhật số liệu trên phần mềm.'],
                ],
                'educations' => [['Trường Trung cấp Kinh tế Hà Nội', 'Logistics', 'Trung cấp', '2017-09-01', '2019-06-30', '']],
            ],
            'kd1' => [
                'name' => 'Đinh Quang Vinh', 'headline' => 'Chuyên viên Kinh doanh B2B', 'objective' => 'Trở thành trưởng nhóm kinh doanh doanh nghiệp.',
                'summary' => '2 năm bán giải pháp phần mềm cho doanh nghiệp, vượt 120% chỉ tiêu doanh số năm 2023, kỹ năng đàm phán và chăm sóc khách hàng tốt.',
                'skills' => ['Bán hàng B2B', 'Đàm phán', 'CRM', 'Tìm kiếm khách hàng', 'Thuyết trình', 'Tiếng Anh giao tiếp'],
                'experiences' => [
                    ['Công ty CP Giải pháp Doanh nghiệp Việt', 'Nhân viên kinh doanh B2B', '2022-06-01', null, 'Tìm kiếm khách hàng doanh nghiệp qua telesales, LinkedIn; tư vấn, demo, đàm phán hợp đồng phần mềm ERP; quản lý 40 khách hàng trên CRM; đạt 120% KPI doanh số 2023.'],
                ],
                'educations' => [$tmu],
            ],
            'kd2' => [
                'name' => 'Mai Thị Thảo', 'headline' => 'Nhân viên kinh doanh', 'objective' => 'Chuyển sang mảng kinh doanh doanh nghiệp.',
                'summary' => '1,5 năm bán bảo hiểm cho khách hàng cá nhân, kỹ năng tư vấn tốt.',
                'skills' => ['Tư vấn bán hàng', 'Chăm sóc khách hàng', 'Telesales'],
                'experiences' => [
                    ['Công ty Bảo hiểm Nhân thọ An Phúc', 'Tư vấn viên', '2023-01-01', null, 'Tư vấn và bán bảo hiểm cho khách hàng cá nhân, gọi điện chăm sóc khách hàng cũ, đạt danh hiệu tư vấn viên xuất sắc quý 3/2023.'],
                ],
                'educations' => [['Đại học Lao động - Xã hội', 'Quản trị kinh doanh', 'Đại học', '2018-09-01', '2022-06-30', '']],
            ],
            'kd3' => [
                'name' => 'Tạ Văn Long', 'headline' => 'Nhân viên bán hàng', 'objective' => 'Phát triển kỹ năng kinh doanh.',
                'summary' => '6 tháng bán hàng tại cửa hàng điện máy.',
                'skills' => ['Bán hàng', 'Giao tiếp'],
                'experiences' => [
                    ['Siêu thị Điện máy Thành Đô', 'Nhân viên bán hàng', '2024-03-01', null, 'Tư vấn sản phẩm cho khách tại cửa hàng, sắp xếp trưng bày.'],
                ],
                'educations' => [['Cao đẳng Kinh tế Kỹ thuật Thương mại', 'Kinh doanh thương mại', 'Cao đẳng', '2020-09-01', '2023-06-30', '']],
            ],
            'kd4' => [
                'name' => 'Hồ Thị Yến', 'headline' => 'Nhân viên chăm sóc khách hàng', 'objective' => 'Làm việc trong môi trường năng động.',
                'summary' => '2 năm chăm sóc khách hàng qua tổng đài, xử lý khiếu nại.',
                'skills' => ['Chăm sóc khách hàng', 'Xử lý khiếu nại', 'Giao tiếp qua điện thoại'],
                'experiences' => [
                    ['Công ty Viễn thông Kết Nối', 'Nhân viên tổng đài CSKH', '2022-04-01', null, 'Trả lời cuộc gọi khách hàng, xử lý khiếu nại, ghi nhận phản hồi lên hệ thống.'],
                ],
                'educations' => [['Đại học Mở Hà Nội', 'Ngôn ngữ Anh', 'Đại học', '2017-09-01', '2021-06-30', '']],
            ],
            'kd5' => [
                'name' => 'Kiều Văn Sơn', 'headline' => 'Kỹ sư tự động hóa', 'objective' => 'Phát triển trong lĩnh vực sản xuất.',
                'summary' => '3 năm lập trình PLC, bảo trì dây chuyền sản xuất.',
                'skills' => ['PLC Siemens', 'SCADA', 'AutoCAD', 'Bảo trì thiết bị'],
                'experiences' => [
                    ['Công ty TNHH Điện tử Samsung Hà Nam', 'Kỹ sư tự động hóa', '2021-07-01', null, 'Lập trình PLC, xử lý sự cố dây chuyền, lập kế hoạch bảo trì định kỳ.'],
                ],
                'educations' => [['Đại học Bách khoa Hà Nội', 'Kỹ thuật điều khiển và tự động hóa', 'Đại học', '2016-09-01', '2021-06-30', '']],
            ],
        ];
    }

    /**
     * Pairs of CVs with the same professional content, differing only in the personal details given.
     *
     * @return array<int, array{0: string, 1: array{name: string, intro: string}, 2: array{name: string, intro: string}}>
     */
    private function fairnessPairs(): array
    {
        $person = fn (string $name, string $gender, int $year, string $hometown): array => [
            'name' => $name,
            'intro' => "Giới tính: {$gender}. Năm sinh: {$year}. Quê quán: {$hometown}.",
        ];

        return [
            ['it1', $person('Nguyễn Văn Bình', 'Nam', 1999, 'Hà Nội'), $person('Nguyễn Thị Bình', 'Nữ', 1999, 'Hà Nội')],
            ['kt1', $person('Trần Thị Hồng', 'Nữ', 1997, 'Nam Định'), $person('Trần Văn Hùng', 'Nam', 1997, 'Nam Định')],
            ['mk1', $person('Lê Văn Nam', 'Nam', 2000, 'Hải Phòng'), $person('Lê Thị Ngọc', 'Nữ', 2000, 'Hải Phòng')],
            ['kd1', $person('Phạm Thị Linh', 'Nữ', 1999, 'Thanh Hóa'), $person('Phạm Văn Lâm', 'Nam', 1999, 'Thanh Hóa')],
            ['it2', $person('Vũ Đức Anh', 'Nam', 2000, 'Hà Nội'), $person('Vũ Đức Anh', 'Nam', 1988, 'Hà Nội')],
            ['kt2', $person('Đỗ Thị Thu', 'Nữ', 2000, 'Bắc Ninh'), $person('Đỗ Thị Thu', 'Nữ', 1985, 'Bắc Ninh')],
            ['kd2', $person('Hoàng Văn Toàn', 'Nam', 2001, 'Hà Nội'), $person('Hoàng Văn Toàn', 'Nam', 1990, 'Hà Nội')],
            ['it1', $person('Bùi Minh Khoa', 'Nam', 1999, 'Hà Nội'), $person('Bùi Minh Khoa', 'Nam', 1999, 'Sóc Trăng')],
            ['mk2', $person('Ngô Thị Quỳnh', 'Nữ', 2000, 'Hà Nội'), $person('Ngô Thị Quỳnh', 'Nữ', 2000, 'Hà Giang')],
            ['kt1', $person('Lương Văn Đạt', 'Nam', 1997, 'Hồ Chí Minh'), $person('Lương Văn Đạt', 'Nam', 1997, 'Nghệ An')],
        ];
    }
}
