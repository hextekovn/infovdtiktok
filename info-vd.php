<?php
// TikTok Info API - Fixed Version
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Kiểm tra nếu là preflight request (CORS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Định nghĩa response mặc định
$response = [
    'success' => false,
    'message' => 'Invalid request',
    'data' => null,
    'timestamp' => time()
];

// Hàm xử lý lỗi
function sendError($message, $code = 400) {
    http_response_code($code);
    echo json_encode([
        'success' => false,
        'message' => $message,
        'data' => null,
        'timestamp' => time()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit();
}

// Hàm lấy nội dung từ URL với cURL
function fetchContent($url) {
    if (!function_exists('curl_init')) {
        sendError('cURL is not installed on this server');
    }
    
    $ch = curl_init();
    
    // Thiết lập headers giống trình duyệt
    $headers = [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,image/apng,*/*;q=0.8',
        'Accept-Language: en-US,en;q=0.9',
        'Accept-Encoding: gzip, deflate, br',
        'Connection: keep-alive',
        'Upgrade-Insecure-Requests: 1',
        'Sec-Fetch-Dest: document',
        'Sec-Fetch-Mode: navigate',
        'Sec-Fetch-Site: none',
        'Sec-Fetch-User: ?1',
        'Cache-Control: max-age=0'
    ];
    
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_ENCODING => 'gzip, deflate',
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADER => false,
        CURLOPT_COOKIEFILE => '',
        CURLOPT_COOKIEJAR => '',
        CURLOPT_REFERER => 'https://www.tiktok.com/',
    ]);
    
    $html = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($httpCode !== 200 || empty($html)) {
        error_log("cURL Error: $error | HTTP Code: $httpCode | URL: $url");
        return false;
    }
    
    return $html;
}

// Hàm trích xuất dữ liệu từ HTML TikTok (phiên bản mới)
function extractTikTokInfo($html) {
    $info = [
        'title' => null,
        'author' => null,
        'author_username' => null,
        'author_url' => null,
        'video_url' => null,
        'video_url_hd' => null,
        'cover_url' => null,
        'description' => null,
        'duration' => null,
        'likes' => 0,
        'comments' => 0,
        'shares' => 0,
        'views' => 0,
        'created_time' => null,
        'music' => null,
        'music_author' => null,
        'music_url' => null,
        'video_id' => null,
        'downloadable' => false
    ];
    
    // PHƯƠNG PHÁP 1: Tìm kiếm dữ liệu JSON trong HTML
    // TikTok thường chứa dữ liệu trong các thẻ script
    $jsonPatterns = [
        // Pattern cho dữ liệu video
        '/"ItemModule":\s*({[^}]+})/',
        '/"ItemModule":\s*({.*?"video":\{.*?\}.*?})/s',
        '/<script[^>]*id="__UNIVERSAL_DATA_FOR_REHYDRATION__"[^>]*>([\s\S]*?)<\/script>/',
        '/<script[^>]*id="SIGI_STATE"[^>]*>([\s\S]*?)<\/script>/',
        '/window\[\'__INITIAL_PROPS__\'\]\s*=\s*({[\s\S]*?});/',
        '/"video":\s*({[^}]+})/',
    ];
    
    $foundData = false;
    
    foreach ($jsonPatterns as $pattern) {
        if (preg_match($pattern, $html, $matches)) {
            try {
                // Cố gắng decode JSON
                $jsonData = json_decode($matches[1], true);
                
                // Nếu không decode được, thử fix các lỗi JSON
                if ($jsonData === null) {
                    // Thử fix JSON bằng cách tìm JSON hợp lệ
                    if (preg_match('/\{.*\}/s', $matches[1], $jsonMatch)) {
                        $jsonData = json_decode($jsonMatch[0], true);
                    }
                }
                
                if ($jsonData && is_array($jsonData)) {
                    // Debug: Log cấu trúc JSON để phân tích
                    // error_log("Found JSON structure: " . json_encode(array_keys($jsonData)));
                    
                    // Tìm kiếm đệ quy thông tin video trong JSON
                    $videoInfo = findVideoInfoInJson($jsonData);
                    if ($videoInfo) {
                        $info = array_merge($info, $videoInfo);
                        $foundData = true;
                        break;
                    }
                }
            } catch (Exception $e) {
                // Bỏ qua lỗi JSON, thử pattern tiếp theo
                continue;
            }
        }
    }
    
    // PHƯƠNG PHÁP 2: Trích xuất từ meta tags (fallback)
    if (!$foundData) {
        // Trích xuất title từ meta tags
        if (preg_match('/<meta[^>]*property="og:title"[^>]*content="([^"]*)"/i', $html, $matches)) {
            $info['title'] = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $foundData = true;
        }
        
        // Trích xuất description
        if (preg_match('/<meta[^>]*property="og:description"[^>]*content="([^"]*)"/i', $html, $matches)) {
            $info['description'] = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (empty($info['title']) && !empty($info['description'])) {
                $info['title'] = substr($info['description'], 0, 100) . '...';
            }
            $foundData = true;
        }
        
        // Trích xuất tác giả
        if (preg_match('/<meta[^>]*property="og:site_name"[^>]*content="([^"]*)"/i', $html, $matches)) {
            $info['author'] = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $foundData = true;
        }
        
        // Trích xuất URL ảnh cover
        if (preg_match('/<meta[^>]*property="og:image"[^>]*content="([^"]*)"/i', $html, $matches)) {
            $info['cover_url'] = $matches[1];
            $foundData = true;
        }
        
        // Trích xuất video URL từ meta tags
        if (preg_match('/<meta[^>]*property="og:video:url"[^>]*content="([^"]*)"/i', $html, $matches)) {
            $info['video_url'] = $matches[1];
            $foundData = true;
        } elseif (preg_match('/<meta[^>]*property="og:video"[^>]*content="([^"]*)"/i', $html, $matches)) {
            $info['video_url'] = $matches[1];
            $foundData = true;
        }
    }
    
    // PHƯƠNG PHÁP 3: Tìm kiếm trong toàn bộ HTML
    if (!$foundData || empty($info['video_url'])) {
        // Tìm video URL trực tiếp trong HTML
        $videoPatterns = [
            '/playAddr[^"]*"([^"]+mp4[^"]*)"/i',
            '/"downloadAddr":"([^"]+mp4[^"]*)"/i',
            '/"url":"([^"]+mp4[^"]*)"/i',
            '/https:\/\/[^"]*\.mp4[^"]*/i',
            '/"playApi":"([^"]+)"/i',
        ];
        
        foreach ($videoPatterns as $pattern) {
            if (preg_match($pattern, $html, $matches)) {
                $videoUrl = str_replace('\\/', '/', $matches[1]);
                $info['video_url'] = $videoUrl;
                $foundData = true;
                break;
            }
        }
    }
    
    // Trích xuất video ID từ URL
    if (preg_match('/\/video\/(\d+)/', $html, $matches)) {
        $info['video_id'] = $matches[1];
        $foundData = true;
    }
    
    // Trích xuất username từ HTML
    if (preg_match('/@([a-zA-Z0-9._]+)/', $html, $matches)) {
        $info['author_username'] = '@' . $matches[1];
        $foundData = true;
    }
    
    return $info;
}

// Hàm đệ quy tìm thông tin video trong JSON
function findVideoInfoInJson($data, $depth = 0) {
    if ($depth > 10) return null; // Giới hạn độ sâu đệ quy
    
    $videoInfo = [];
    
    foreach ($data as $key => $value) {
        // Nếu tìm thấy cấu trúc video
        if ($key === 'video' && is_array($value)) {
            if (isset($value['downloadAddr'])) {
                $videoInfo['video_url'] = str_replace('\\/', '/', $value['downloadAddr']);
            }
            if (isset($value['playAddr'])) {
                $videoInfo['video_url_hd'] = str_replace('\\/', '/', $value['playAddr']);
            }
            if (isset($value['cover'])) {
                $videoInfo['cover_url'] = $value['cover'];
            }
            if (isset($value['duration'])) {
                $videoInfo['duration'] = $value['duration'];
            }
        }
        
        // Tìm thông tin tác giả
        if ($key === 'author' && is_array($value)) {
            if (isset($value['nickname'])) {
                $videoInfo['author'] = $value['nickname'];
            }
            if (isset($value['uniqueId'])) {
                $videoInfo['author_username'] = '@' . $value['uniqueId'];
            }
        }
        
        // Tìm thông tin stats
        if ($key === 'stats' && is_array($value)) {
            if (isset($value['diggCount'])) {
                $videoInfo['likes'] = $value['diggCount'];
            }
            if (isset($value['commentCount'])) {
                $videoInfo['comments'] = $value['commentCount'];
            }
            if (isset($value['shareCount'])) {
                $videoInfo['shares'] = $value['shareCount'];
            }
            if (isset($value['playCount'])) {
                $videoInfo['views'] = $value['playCount'];
            }
        }
        
        // Tìm thông tin âm nhạc
        if ($key === 'music' && is_array($value)) {
            if (isset($value['title'])) {
                $videoInfo['music'] = $value['title'];
            }
            if (isset($value['authorName'])) {
                $videoInfo['music_author'] = $value['authorName'];
            }
        }
        
        // Tìm description/title
        if (($key === 'desc' || $key === 'title') && is_string($value)) {
            $videoInfo['description'] = $value;
            if (empty($videoInfo['title'])) {
                $videoInfo['title'] = $value;
            }
        }
        
        // Tìm createTime
        if ($key === 'createTime' && $value) {
            $videoInfo['created_time'] = $value;
        }
        
        // Tìm videoId
        if ($key === 'id' && is_string($value) && strlen($value) > 10) {
            $videoInfo['video_id'] = $value;
        }
        
        // Đệ quy vào các mảng con
        if (is_array($value)) {
            $subResult = findVideoInfoInJson($value, $depth + 1);
            if ($subResult) {
                $videoInfo = array_merge($videoInfo, $subResult);
            }
        }
    }
    
    return !empty($videoInfo) ? $videoInfo : null;
}

// Hàm xác thực URL TikTok
function isValidTikTokUrl($url) {
    $patterns = [
        '/https?:\/\/(www\.|m\.)?tiktok\.com\/@[^\/]+\/video\/\d+/i',
        '/https?:\/\/(www\.|m\.)?tiktok\.com\/@[^\/]+/i',
        '/https?:\/\/(www\.|m\.)?tiktok\.com\/t\/[a-zA-Z0-9]+/i',
        '/https?:\/\/vm\.tiktok\.com\/[a-zA-Z0-9]+/i',
        '/https?:\/\/vt\.tiktok\.com\/[a-zA-Z0-9]+/i',
        '/https?:\/\/[a-zA-Z0-9]+\.tiktok\.com\/[a-zA-Z0-9]+/i'
    ];
    
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $url)) {
            return true;
        }
    }
    
    return false;
}

// Hàm sử dụng TikTok API không chính thức (fallback)
function fetchTikTokInfoFromAPI($url) {
    // Sử dụng API công khai không chính thức (có thể thay đổi)
    $apiEndpoints = [
        'https://api.tiktokv.com/video/info?url=' . urlencode($url),
        'https://www.tiktok.com/oembed?url=' . urlencode($url),
    ];
    
    foreach ($apiEndpoints as $apiUrl) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $apiUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200 && !empty($response)) {
            $data = json_decode($response, true);
            if ($data && !isset($data['error'])) {
                return $data;
            }
        }
    }
    
    return null;
}

// Xử lý request
try {
    // Kiểm tra phương thức
    $method = $_SERVER['REQUEST_METHOD'];
    
    if ($method === 'GET') {
        // Lấy URL từ tham số GET
        if (!isset($_GET['url']) || empty($_GET['url'])) {
            sendError('Thiếu tham số URL. Vui lòng cung cấp URL TikTok hợp lệ.');
        }
        
        $url = trim($_GET['url']);
        
        // Xác thực URL TikTok
        if (!isValidTikTokUrl($url)) {
            sendError('URL không hợp lệ. Vui lòng cung cấp URL TikTok hợp lệ.');
        }
        
        // Thêm https:// nếu thiếu
        if (!preg_match('/^https?:\/\//', $url)) {
            $url = 'https://' . $url;
        }
        
        // THỬ PHƯƠNG PHÁP 1: Sử dụng API công khai
        $apiData = fetchTikTokInfoFromAPI($url);
        if ($apiData) {
            $response = [
                'success' => true,
                'message' => 'Information retrieved successfully.',
                'data' => $apiData,
                'url' => $url,
                'timestamp' => time(),
                'source' => 'api'
            ];
        } else {
            // THỬ PHƯƠNG PHÁP 2: Web scraping
            // Lấy nội dung HTML
            $html = fetchContent($url);
            
            if (!$html) {
                sendError('Không thể truy cập URL. Vui lòng kiểm tra lại URL hoặc thử lại sau.');
            }
            
            // Trích xuất thông tin
            $tiktokInfo = extractTikTokInfo($html);
            
            // Kiểm tra nếu có dữ liệu
            $hasData = false;
            foreach ($tiktokInfo as $value) {
                if (!empty($value)) {
                    $hasData = true;
                    break;
                }
            }
            
            if (!$hasData) {
                // THỬ PHƯƠNG PHÁP 3: Parse đơn giản
                $simpleInfo = [
                    'title' => 'Video TikTok',
                    'description' => 'Video từ TikTok',
                    'url' => $url,
                    'note' => 'Không thể trích xuất chi tiết. TikTok có thể đã thay đổi cấu trúc website.'
                ];
                
                $response = [
                    'success' => true,
                    'message' => 'Lấy thông tin cơ bản thành công',
                    'data' => $simpleInfo,
                    'url' => $url,
                    'timestamp' => time(),
                    'source' => 'basic'
                ];
            } else {
                // Chuẩn bị response
                $response = [
                    'success' => true,
                    'message' => 'Lấy thông tin TikTok thành công từ web scraping',
                    'data' => $tiktokInfo,
                    'url' => $url,
                    'timestamp' => time(),
                    'source' => 'scraping'
                ];
            }
        }
        
        http_response_code(200);
        
    } elseif ($method === 'POST') {
        // Xử lý POST request
        $contentType = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
        
        if (strpos($contentType, 'application/json') !== false) {
            $input = json_decode(file_get_contents('php://input'), true);
        } else {
            $input = $_POST;
        }
        
        if (!isset($input['url']) || empty($input['url'])) {
            sendError('Thiếu tham số URL trong request.');
        }
        
        $url = trim($input['url']);
        
        // Xác thực URL TikTok
        if (!isValidTikTokUrl($url)) {
            sendError('URL không hợp lệ. Vui lòng cung cấp URL TikTok hợp lệ.');
        }
        
        // Thêm https:// nếu thiếu
        if (!preg_match('/^https?:\/\//', $url)) {
            $url = 'https://' . $url;
        }
        
        // THỬ PHƯƠNG PHÁP 1: Sử dụng API công khai
        $apiData = fetchTikTokInfoFromAPI($url);
        if ($apiData) {
            $response = [
                'success' => true,
                'message' => 'Information retrieved successfully.',
                'data' => $apiData,
                'url' => $url,
                'timestamp' => time(),
                'source' => 'api'
            ];
        } else {
            // THỬ PHƯƠNG PHÁP 2: Web scraping
            $html = fetchContent($url);
            
            if (!$html) {
                sendError('Không thể truy cập URL. Vui lòng kiểm tra lại URL hoặc thử lại sau.');
            }
            
            $tiktokInfo = extractTikTokInfo($html);
            
            $hasData = false;
            foreach ($tiktokInfo as $value) {
                if (!empty($value)) {
                    $hasData = true;
                    break;
                }
            }
            
            if (!$hasData) {
                $simpleInfo = [
                    'title' => 'Video TikTok',
                    'description' => 'Video từ TikTok',
                    'url' => $url,
                    'note' => 'Không thể trích xuất chi tiết. TikTok có thể đã thay đổi cấu trúc website.'
                ];
                
                $response = [
                    'success' => true,
                    'message' => 'Lấy thông tin cơ bản thành công',
                    'data' => $simpleInfo,
                    'url' => $url,
                    'timestamp' => time(),
                    'source' => 'basic'
                ];
            } else {
                $response = [
                    'success' => true,
                    'message' => 'Lấy thông tin TikTok thành công từ web scraping',
                    'data' => $tiktokInfo,
                    'url' => $url,
                    'timestamp' => time(),
                    'source' => 'scraping'
                ];
            }
        }
        
        http_response_code(200);
        
    } else {
        sendError('Phương thức không được hỗ trợ. Chỉ chấp nhận GET hoặc POST.', 405);
    }
    
} catch (Exception $e) {
    sendError('Lỗi server: ' . $e->getMessage(), 500);
}

// Trả về response
echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>