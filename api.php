<?php
require_once 'config.php';

$action = $_GET['action'] ?? '';

switch($action) {
    case 'schools': getSchools(); break;
    case 'posts': getPosts(); break;
    case 'stats': getStats(); break;
    case 'feedbacks': getFeedbacks(); break;
    case 'submit_post': submitPost(); break;
    case 'submit_feedback': submitFeedback(); break;
    case 'get_banned_words': getBannedWords(); break;
    case 'add_banned_word': addBannedWord(); break;
    case 'delete_banned_word': deleteBannedWord(); break;
    case 'get_violations': getViolations(); break;
    case 'submit_survey': submitSurvey(); break;
    case 'get_surveys': getSurveys(); break;
    case 'get_survey_detail': getSurveyDetail(); break;
    case 'mark_survey_viewed': markSurveyViewed(); break;
    default: echo json_encode(['success' => false, 'message' => 'Invalid action']);
}

function getSchools() {
    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false, 'message' => 'DB error']); exit(); }
    $result = $conn->query("SELECT id, name, code FROM schools ORDER BY name ASC");
    $schools = [];
    if ($result) while ($row = $result->fetch_assoc()) $schools[] = $row;
    closeDBConnection($conn);
    echo json_encode(['success' => true, 'schools' => $schools], JSON_UNESCAPED_UNICODE);
}

function getPosts() {
    $limit = min(max(intval($_GET['limit'] ?? 20), 1), 100);
    $offset = max(intval($_GET['offset'] ?? 0), 0);
    $school_id = intval($_GET['school_id'] ?? 0);

    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false]); exit(); }

    $sql = "SELECT id, title, content, mood, is_anonymous, student_name, student_class, created_at FROM sharing_posts WHERE status = 'approved'";
    if ($school_id) $sql .= " AND school_id = $school_id";
    $sql .= " ORDER BY created_at DESC LIMIT $limit OFFSET $offset";

    $result = $conn->query($sql);
    $posts = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $posts[] = [
                'id' => $row['id'],
                'title' => $row['title'],
                'content' => $row['content'],
                'mood' => $row['mood'],
                'mood_label' => getMoodLabel($row['mood']),
                'time_ago' => getTimeAgo($row['created_at']),
                'author' => $row['is_anonymous'] == 1 ? 'Ẩn danh' : $row['student_name'],
                'avatar' => $row['is_anonymous'] == 1 ? 'A' : strtoupper(mb_substr($row['student_name'], 0, 1)),
                'student_class' => $row['student_class']
            ];
        }
    }

    closeDBConnection($conn);
    echo json_encode(['success' => true, 'posts' => $posts], JSON_UNESCAPED_UNICODE);
}

function getStats() {
    $school_id = intval($_GET['school_id'] ?? 0);
    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false]); exit(); }

    $sql = "SELECT mood, COUNT(*) as count FROM sharing_posts WHERE status = 'approved'";
    if ($school_id) $sql .= " AND school_id = $school_id";
    $sql .= " GROUP BY mood";

    $result = $conn->query($sql);
    $mood_stats = ['happy' => 0, 'sad' => 0, 'excited' => 0, 'anxious' => 0, 'calm' => 0];
    $total = 0;

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $mood_stats[$row['mood']] = (int)$row['count'];
            $total += (int)$row['count'];
        }
    }

    $mood_percentages = [];
    foreach ($mood_stats as $mood => $count) {
        $mood_percentages[$mood] = $total > 0 ? round(($count / $total) * 100, 1) : 0;
    }

    closeDBConnection($conn);
    echo json_encode(['success' => true, 'total_posts' => $total, 'mood_counts' => $mood_stats, 'mood_percentages' => $mood_percentages], JSON_UNESCAPED_UNICODE);
}

function getFeedbacks() {
    $school_id = intval($_GET['school_id'] ?? 0);
    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false]); exit(); }

    $sql = "SELECT id, name, content, created_at FROM feedback WHERE 1=1";
    if ($school_id) $sql .= " AND school_id = $school_id";
    $sql .= " ORDER BY created_at DESC LIMIT 50";

    $result = $conn->query($sql);
    $feedbacks = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $feedbacks[] = [
                'id' => $row['id'],
                'name' => $row['name'] ?? 'Ẩn danh',
                'content' => $row['content'],
                'time_ago' => getTimeAgo($row['created_at'])
            ];
        }
    }

    closeDBConnection($conn);
    echo json_encode(['success' => true, 'feedbacks' => $feedbacks], JSON_UNESCAPED_UNICODE);
}

function submitPost() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['success' => false]); exit(); }

    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    $content = trim($data['content'] ?? '');
    $school_id = intval($data['school_id'] ?? 0);
    $is_anonymous = intval($data['is_anonymous'] ?? 1);
    $mood = $data['mood'] ?? 'calm';
    $title = trim($data['title'] ?? '');

    if (strlen($content) < 10 || !$school_id) {
        echo json_encode(['success' => false, 'message' => 'Dữ liệu không hợp lệ']);
        exit();
    }

    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false, 'message' => 'Lỗi kết nối']); exit(); }

    // CHECK TỪ CẤM
    $banned_word_found = checkBannedWords($conn, $content . ' ' . $title);
    if ($banned_word_found) {
        // Ghi log vi phạm
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $content_preview = mb_substr($content, 0, 500);
        $log_sql = "INSERT INTO violation_logs (content_preview, banned_word_found, ip_address, school_id) VALUES (?, ?, ?, ?)";
        $log_stmt = $conn->prepare($log_sql);
        $log_stmt->bind_param("sssi", $content_preview, $banned_word_found, $ip, $school_id);
        $log_stmt->execute();
        $log_stmt->close();

        closeDBConnection($conn);
        echo json_encode(['success' => false, 'message' => '❌ Nội dung không phù hợp. Vui lòng sử dụng ngôn ngữ lịch sự.']);
        exit();
    }

    $student_name = $is_anonymous == 0 ? trim($data['student_name'] ?? '') : null;
    $student_class = $is_anonymous == 0 ? trim($data['student_class'] ?? '') : null;
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;

    $sql = "INSERT INTO sharing_posts (title, content, mood, is_anonymous, student_name, student_class, school_id, ip_address, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'approved')";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sssissis", $title, $content, $mood, $is_anonymous, $student_name, $student_class, $school_id, $ip);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => '✅ Chia sẻ thành công! Bài viết của bạn đã được đăng.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Không thể lưu bài viết']);
    }

    $stmt->close();
    closeDBConnection($conn);
}

function submitFeedback() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['success' => false]); exit(); }

    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    $content = trim($data['content'] ?? '');
    $school_id = intval($data['school_id'] ?? 0);
    $name = trim($data['name'] ?? '');

    if (strlen($content) < 10 || !$school_id) {
        echo json_encode(['success' => false, 'message' => 'Dữ liệu không hợp lệ']);
        exit();
    }

    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false]); exit(); }

    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $sql = "INSERT INTO feedback (name, content, school_id, ip_address) VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssis", $name, $content, $school_id, $ip);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Cảm ơn bạn đã góp ý! Chúng tôi sẽ xem xét và cải thiện dịch vụ.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Lỗi lưu dữ liệu']);
    }

    $stmt->close();
    closeDBConnection($conn);
}

function getBannedWords() {
    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false]); exit(); }

    $result = $conn->query("SELECT id, word, created_at FROM banned_words ORDER BY id DESC");
    $words = [];
    if ($result) while ($row = $result->fetch_assoc()) $words[] = $row;

    closeDBConnection($conn);
    echo json_encode(['success' => true, 'words' => $words], JSON_UNESCAPED_UNICODE);
}

function addBannedWord() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['success' => false]); exit(); }

    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    $word = trim($data['word'] ?? '');

    if (!$word) { echo json_encode(['success' => false, 'message' => 'Từ không được để trống']); exit(); }

    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false]); exit(); }

    $sql = "INSERT INTO banned_words (word) VALUES (?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $word);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Đã thêm từ cấm']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Từ đã tồn tại hoặc lỗi']);
    }

    $stmt->close();
    closeDBConnection($conn);
}

function deleteBannedWord() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['success' => false]); exit(); }

    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    $id = intval($data['id'] ?? 0);

    if (!$id) { echo json_encode(['success' => false]); exit(); }

    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false]); exit(); }

    $sql = "DELETE FROM banned_words WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Đã xóa từ cấm']);
    } else {
        echo json_encode(['success' => false]);
    }

    $stmt->close();
    closeDBConnection($conn);
}

function getViolations() {
    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false]); exit(); }

    $result = $conn->query("SELECT * FROM violation_logs ORDER BY created_at DESC LIMIT 100");
    $logs = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $logs[] = [
                'id' => $row['id'],
                'content_preview' => $row['content_preview'],
                'banned_word_found' => $row['banned_word_found'],
                'ip_address' => $row['ip_address'],
                'created_at' => $row['created_at'],
                'time_ago' => getTimeAgo($row['created_at'])
            ];
        }
    }

    closeDBConnection($conn);
    echo json_encode(['success' => true, 'logs' => $logs], JSON_UNESCAPED_UNICODE);
}

function checkBannedWords($conn, $text) {
    $result = $conn->query("SELECT word FROM banned_words");
    if (!$result) return false;

    $banned_words = [];
    while ($row = $result->fetch_assoc()) {
        $banned_words[] = $row['word'];
    }

    $text_lower = mb_strtolower($text, 'UTF-8');
    $text_no_tone = removeVietnameseTones($text_lower);

    foreach ($banned_words as $word) {
        $word_lower = mb_strtolower($word, 'UTF-8');
        $word_no_tone = removeVietnameseTones($word_lower);

        if (strpos($text_lower, $word_lower) !== false || strpos($text_no_tone, $word_no_tone) !== false) {
            return $word;
        }
    }

    return false;
}

function removeVietnameseTones($str) {
    $str = preg_replace("/(à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ)/", 'a', $str);
    $str = preg_replace("/(è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ)/", 'e', $str);
    $str = preg_replace("/(ì|í|ị|ỉ|ĩ)/", 'i', $str);
    $str = preg_replace("/(ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ)/", 'o', $str);
    $str = preg_replace("/(ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ)/", 'u', $str);
    $str = preg_replace("/(ỳ|ý|ỵ|ỷ|ỹ)/", 'y', $str);
    $str = preg_replace("/(đ)/", 'd', $str);
    $str = preg_replace("/(À|Á|Ạ|Ả|Ã|Â|Ầ|Ấ|Ậ|Ẩ|Ẫ|Ă|Ằ|Ắ|Ặ|Ẳ|Ẵ)/", 'A', $str);
    $str = preg_replace("/(È|É|Ẹ|Ẻ|Ẽ|Ê|Ề|Ế|Ệ|Ể|Ễ)/", 'E', $str);
    $str = preg_replace("/(Ì|Í|Ị|Ỉ|Ĩ)/", 'I', $str);
    $str = preg_replace("/(Ò|Ó|Ọ|Ỏ|Õ|Ô|Ồ|Ố|Ộ|Ổ|Ỗ|Ơ|Ờ|Ớ|Ợ|Ở|Ỡ)/", 'O', $str);
    $str = preg_replace("/(Ù|Ú|Ụ|Ủ|Ũ|Ư|Ừ|Ứ|Ự|Ử|Ữ)/", 'U', $str);
    $str = preg_replace("/(Ỳ|Ý|Ỵ|Ỷ|Ỹ)/", 'Y', $str);
    $str = preg_replace("/(Đ)/", 'D', $str);
    return $str;
}

function getTimeAgo($timestamp) {
    $diff = time() - strtotime($timestamp);
    $minutes = round($diff / 60);
    $hours = round($diff / 3600);
    $days = round($diff / 86400);

    if ($diff <= 60) return "Vừa xong";
    else if ($minutes <= 60) return ($minutes == 1 ? "1" : $minutes) . " phút trước";
    else if ($hours <= 24) return ($hours == 1 ? "1" : $hours) . " giờ trước";
    else return ($days == 1 ? "1" : $days) . " ngày trước";
}

function getMoodLabel($mood) {
    $labels = ['happy' => '😊 Vui vẻ', 'sad' => '😢 Buồn bã', 'excited' => '🎉 Phấn khích', 'anxious' => '😰 Lo lắng', 'calm' => '😌 Bình thản'];
    return $labels[$mood] ?? '😌 Bình thản';
}
?>

function submitSurvey() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['success' => false]); exit(); }

    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    $school_id = intval($data['school_id'] ?? 0);
    $survey_type = $data['survey_type'] ?? '';
    $gender = $data['gender'] ?? '';
    $answers = $data['answers'] ?? [];
    $email = isset($data['email']) ? trim($data['email']) : null;

    if (!$school_id || !$survey_type || !$gender || empty($answers)) {
        echo json_encode(['success' => false, 'message' => 'Dữ liệu không đầy đủ']);
        exit();
    }

    // Tính tổng điểm
    $total_score = array_sum($answers);

    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false, 'message' => 'Lỗi kết nối']); exit(); }

    $answers_json = json_encode($answers);
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;

    $sql = "INSERT INTO survey_results (school_id, survey_type, gender, answers, total_score, email, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("isssis", $school_id, $survey_type, $gender, $answers_json, $total_score, $email, $ip);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Đã lưu kết quả khảo sát', 'survey_id' => $stmt->insert_id]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Không thể lưu kết quả']);
    }

    $stmt->close();
    closeDBConnection($conn);
}

function getSurveys() {
    $school_id = intval($_GET['school_id'] ?? 0);
    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false]); exit(); }

    $sql = "SELECT id, survey_type, gender, total_score, email, created_at, is_viewed FROM survey_results WHERE 1=1";
    if ($school_id) $sql .= " AND school_id = $school_id";
    $sql .= " ORDER BY created_at DESC LIMIT 100";

    $result = $conn->query($sql);
    $surveys = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $surveys[] = [
                'id' => $row['id'],
                'survey_type' => $row['survey_type'],
                'gender' => $row['gender'],
                'total_score' => $row['total_score'],
                'email' => $row['email'],
                'created_at' => $row['created_at'],
                'time_ago' => getTimeAgo($row['created_at']),
                'is_viewed' => $row['is_viewed']
            ];
        }
    }

    closeDBConnection($conn);
    echo json_encode(['success' => true, 'surveys' => $surveys], JSON_UNESCAPED_UNICODE);
}

function getSurveyDetail() {
    $id = intval($_GET['id'] ?? 0);
    if (!$id) { echo json_encode(['success' => false]); exit(); }

    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false]); exit(); }

    $sql = "SELECT * FROM survey_results WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        $detail = [
            'id' => $row['id'],
            'survey_type' => $row['survey_type'],
            'gender' => $row['gender'],
            'answers' => json_decode($row['answers'], true),
            'total_score' => $row['total_score'],
            'email' => $row['email'],
            'created_at' => $row['created_at'],
            'is_viewed' => $row['is_viewed']
        ];
        echo json_encode(['success' => true, 'survey' => $detail], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode(['success' => false, 'message' => 'Không tìm thấy']);
    }

    $stmt->close();
    closeDBConnection($conn);
}

function markSurveyViewed() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { echo json_encode(['success' => false]); exit(); }

    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    $id = intval($data['id'] ?? 0);

    if (!$id) { echo json_encode(['success' => false]); exit(); }

    $conn = getDBConnection();
    if (!$conn) { echo json_encode(['success' => false]); exit(); }

    $sql = "UPDATE survey_results SET is_viewed = 1 WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false]);
    }

    $stmt->close();
    closeDBConnection($conn);
}
