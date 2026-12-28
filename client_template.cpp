/*
 * ============================================================================
 *  Tpsno 加密通讯客户端示例（由后台应用管理自动生成）
 *  协议版本 : v2
 *  加密方式 : __ENC_MODE__
 *
 *  编译 (MSVC)  : cl /EHsc /std:c++17 tpsno_client.cpp /link winhttp.lib bcrypt.lib
 *  编译 (MinGW) : g++ -std=c++17 tpsno_client.cpp -lwinhttp -lbcrypt -o client.exe
 *
 *  只依赖 Windows 自带的 WinHTTP + BCrypt(CNG)，无需 OpenSSL 等第三方库。
 *  协议要点：
 *    1. app_id / app_secret 不出现在请求正文，双方用 HKDF-SHA256 派生 enc_key / mac_key
 *    2. 请求与响应均加密，明文只存在客户端内存与服务端进程内
 *    3. 每个请求带 ts + 随机 nonce + HMAC-SHA256 信封签名，服务端做防重放
 * ============================================================================
 */

#include <windows.h>
#include <winhttp.h>
#include <bcrypt.h>
#include <string>
#include <vector>
#include <thread>
#include <atomic>
#include <chrono>
#include <iostream>
#include <sstream>
#include <fstream>
#include <cstdio>
#include <cstring>
#include <ctime>
#include <cctype>
#include <cstdlib>
#include <utility>
#include <algorithm>

#pragma comment(lib, "winhttp.lib")
#pragma comment(lib, "bcrypt.lib")

// ======================== 配置区（自动生成） ========================

static const wchar_t* SERVER_HOST   = L"__SERVER_HOST__";
static const int      SERVER_PORT   = __SERVER_PORT__;
static const bool     USE_HTTPS     = __USE_HTTPS__;

static const std::string APP_ID     = "__APP_ID__";
static const std::string APP_SECRET = "__APP_SECRET__";
static const std::string ENC_MODE   = "__ENC_MODE__";

static const std::string CLIENT_VERSION = "1.0.0";
static const std::string DOWNLOAD_URL   = "__DOWNLOAD_URL__";

static const int HEARTBEAT_INTERVAL = 60;

// ======================== 全局状态 ========================

static std::atomic<bool> g_shouldExit{false};
static std::atomic<bool> g_verified{false};

enum class AuthMode { CARD, ACCOUNT };
static AuthMode    g_mode = AuthMode::CARD;
static std::string g_card;
static int         g_userId = 0;
static std::string g_username;
static std::string g_password;
static std::string g_apiToken;

static std::vector<BYTE> g_encKey;
static std::vector<BYTE> g_macKey;

static std::string GetDeviceId() {
    return "DEVICE-" + std::to_string(GetCurrentProcessId());
}

// ======================== 基础工具：字节 / Hex / Base64 ========================

static std::vector<BYTE> ToBytes(const std::string& s) {
    return std::vector<BYTE>(s.begin(), s.end());
}

static std::string ToStr(const std::vector<BYTE>& v) {
    return v.empty() ? std::string() : std::string((const char*)v.data(), v.size());
}

static std::string BytesToHex(const std::vector<BYTE>& data) {
    std::string out;
    out.reserve(data.size() * 2);
    for (BYTE b : data) {
        char buf[4];
        snprintf(buf, sizeof(buf), "%02x", (unsigned int)b);
        out += buf;
    }
    return out;
}

static std::vector<BYTE> RandomBytes(size_t n) {
    std::vector<BYTE> v(n);
    if (n == 0) return v;
    BCryptGenRandom(NULL, v.data(), (ULONG)n, BCRYPT_USE_SYSTEM_PREFERRED_RNG);
    return v;
}

static std::string B64Encode(const std::vector<BYTE>& data) {
    static const char* table = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/";
    std::string out;
    size_t i = 0;
    while (i + 2 < data.size()) {
        unsigned int v = (data[i] << 16) | (data[i + 1] << 8) | data[i + 2];
        out += table[(v >> 18) & 63];
        out += table[(v >> 12) & 63];
        out += table[(v >> 6) & 63];
        out += table[v & 63];
        i += 3;
    }
    if (i + 1 < data.size()) {
        unsigned int v = (data[i] << 16) | (data[i + 1] << 8);
        out += table[(v >> 18) & 63];
        out += table[(v >> 12) & 63];
        out += table[(v >> 6) & 63];
        out += '=';
    } else if (i < data.size()) {
        unsigned int v = (data[i] << 16);
        out += table[(v >> 18) & 63];
        out += table[(v >> 12) & 63];
        out += "==";
    }
    return out;
}

static std::vector<BYTE> B64Decode(const std::string& in) {
    static const std::vector<int> index = [] {
        std::vector<int> t(256, -1);
        const char* table = "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/";
        for (int i = 0; table[i]; i++) t[(unsigned char)table[i]] = i;
        return t;
    }();
    std::vector<BYTE> out;
    int val = 0, bits = 0;
    for (unsigned char c : in) {
        if (c == '=' ) break;
        int d = index[c];
        if (d < 0) continue;
        val = (val << 6) + d;
        bits += 6;
        if (bits >= 8) {
            bits -= 8;
            out.push_back((BYTE)((val >> bits) & 0xff));
            val &= (1 << bits) - 1;
        }
    }
    return out;
}

// ======================== HMAC-SHA256 / HKDF-SHA256 ========================

static std::vector<BYTE> HmacSha256(const std::vector<BYTE>& key, const std::vector<BYTE>& data) {
    std::vector<BYTE> digest;
    BCRYPT_ALG_HANDLE hAlg = NULL;
    if (BCryptOpenAlgorithmProvider(&hAlg, BCRYPT_SHA256_ALGORITHM, NULL, BCRYPT_ALG_HANDLE_HMAC_FLAG) != 0) {
        return digest;
    }
    BCRYPT_HASH_HANDLE hHash = NULL;
    if (BCryptCreateHash(hAlg, &hHash, NULL, 0,
                         (PUCHAR)key.data(), (ULONG)key.size(), 0) == 0) {
        if (BCryptHashData(hHash, (PUCHAR)data.data(), (ULONG)data.size(), 0) == 0) {
            digest.resize(32);
            BCryptFinishHash(hHash, digest.data(), 32, 0);
        }
        BCryptDestroyHash(hHash);
    }
    BCryptCloseAlgorithmProvider(hAlg, 0);
    return digest;
}

static std::string HmacHex(const std::vector<BYTE>& key, const std::string& data) {
    return BytesToHex(HmacSha256(key, ToBytes(data)));
}

// HKDF-SHA256：与 PHP hash_hkdf('sha256', secret, 32, info, salt) 完全对应
static std::vector<BYTE> HkdfSha256(const std::vector<BYTE>& ikm,
                                   const std::vector<BYTE>& salt,
                                   const std::string& info,
                                   size_t outLen) {
    std::vector<BYTE> prk = HmacSha256(salt, ikm);
    std::vector<BYTE> okm;
    std::vector<BYTE> t;
    for (unsigned int counter = 1; okm.size() < outLen; counter++) {
        std::vector<BYTE> msg = t;
        msg.insert(msg.end(), info.begin(), info.end());
        msg.push_back((BYTE)counter);
        t = HmacSha256(prk, msg);
        okm.insert(okm.end(), t.begin(), t.end());
    }
    okm.resize(outLen);
    return okm;
}

static void DeriveKeys() {
    g_encKey = HkdfSha256(ToBytes(APP_SECRET), ToBytes(APP_ID),
                          "tpsno-enc-v2:" + ENC_MODE, 32);
    g_macKey = HkdfSha256(ToBytes(APP_SECRET), ToBytes(APP_ID),
                          "tpsno-mac-v2:" + ENC_MODE, 32);
}

// ======================== AES-256-GCM（BCrypt/CNG） ========================

static bool AesGcmEncrypt(const std::vector<BYTE>& key,
                          const std::vector<BYTE>& iv,
                          const std::vector<BYTE>& plain,
                          const std::string& aad,
                          std::vector<BYTE>& outCt,
                          std::vector<BYTE>& outTag) {
    BCRYPT_ALG_HANDLE hAlg = NULL;
    BCRYPT_KEY_HANDLE hKey = NULL;
    bool ok = false;

    if (BCryptOpenAlgorithmProvider(&hAlg, BCRYPT_AES_ALGORITHM, NULL, 0) != 0) return false;
    if (BCryptSetProperty(hAlg, BCRYPT_CHAINING_MODE,
                          (PUCHAR)BCRYPT_CHAIN_MODE_GCM,
                          sizeof(BCRYPT_CHAIN_MODE_GCM), 0) != 0) {
        BCryptCloseAlgorithmProvider(hAlg, 0);
        return false;
    }
    if (BCryptGenerateSymmetricKey(hAlg, &hKey, NULL, 0,
                                   (PUCHAR)key.data(), (ULONG)key.size(), 0) != 0) {
        BCryptCloseAlgorithmProvider(hAlg, 0);
        return false;
    }

    outTag.assign(16, 0);
    BCRYPT_AUTHENTICATED_CIPHER_MODE_INFO info;
    BCRYPT_INIT_AUTH_MODE_INFO(info);
    info.pbNonce    = (PUCHAR)iv.data();
    info.cbNonce    = (ULONG)iv.size();
    info.pbAuthData = aad.empty() ? NULL : (PUCHAR)aad.data();
    info.cbAuthData = (ULONG)aad.size();
    info.pbTag      = outTag.data();
    info.cbTag      = (ULONG)outTag.size();

    ULONG cbOut = 0;
    if (BCryptEncrypt(hKey, (PUCHAR)plain.data(), (ULONG)plain.size(), &info,
                      NULL, 0, NULL, 0, &cbOut, 0) == 0) {
        outCt.resize(cbOut);
        ok = BCryptEncrypt(hKey, (PUCHAR)plain.data(), (ULONG)plain.size(), &info,
                           NULL, 0, outCt.data(), (ULONG)outCt.size(), &cbOut, 0) == 0;
        outCt.resize(cbOut);
    }

    BCryptDestroyKey(hKey);
    BCryptCloseAlgorithmProvider(hAlg, 0);
    return ok;
}

static bool AesGcmDecrypt(const std::vector<BYTE>& key,
                          const std::vector<BYTE>& iv,
                          const std::vector<BYTE>& ct,
                          const std::string& aad,
                          const std::vector<BYTE>& tag,
                          std::vector<BYTE>& outPlain) {
    BCRYPT_ALG_HANDLE hAlg = NULL;
    BCRYPT_KEY_HANDLE hKey = NULL;
    bool ok = false;

    if (BCryptOpenAlgorithmProvider(&hAlg, BCRYPT_AES_ALGORITHM, NULL, 0) != 0) return false;
    if (BCryptSetProperty(hAlg, BCRYPT_CHAINING_MODE,
                          (PUCHAR)BCRYPT_CHAIN_MODE_GCM,
                          sizeof(BCRYPT_CHAIN_MODE_GCM), 0) != 0) {
        BCryptCloseAlgorithmProvider(hAlg, 0);
        return false;
    }
    if (BCryptGenerateSymmetricKey(hAlg, &hKey, NULL, 0,
                                   (PUCHAR)key.data(), (ULONG)key.size(), 0) != 0) {
        BCryptCloseAlgorithmProvider(hAlg, 0);
        return false;
    }

    BCRYPT_AUTHENTICATED_CIPHER_MODE_INFO info;
    BCRYPT_INIT_AUTH_MODE_INFO(info);
    info.pbNonce    = (PUCHAR)iv.data();
    info.cbNonce    = (ULONG)iv.size();
    info.pbAuthData = aad.empty() ? NULL : (PUCHAR)aad.data();
    info.cbAuthData = (ULONG)aad.size();
    info.pbTag      = (PUCHAR)tag.data();
    info.cbTag      = (ULONG)tag.size();

    ULONG cbOut = 0;
    if (BCryptDecrypt(hKey, (PUCHAR)ct.data(), (ULONG)ct.size(), &info,
                      NULL, 0, NULL, 0, &cbOut, 0) == 0) {
        outPlain.resize(cbOut);
        ok = BCryptDecrypt(hKey, (PUCHAR)ct.data(), (ULONG)ct.size(), &info,
                           NULL, 0, outPlain.data(), (ULONG)outPlain.size(), &cbOut, 0) == 0;
        outPlain.resize(cbOut);
    }

    BCryptDestroyKey(hKey);
    BCryptCloseAlgorithmProvider(hAlg, 0);
    return ok;
}

// ======================== AES-256-CBC + PKCS7 ========================

static bool AesCbcEncrypt(const std::vector<BYTE>& key,
                          const std::vector<BYTE>& iv,
                          const std::vector<BYTE>& plain,
                          std::vector<BYTE>& outCt) {
    BCRYPT_ALG_HANDLE hAlg = NULL;
    BCRYPT_KEY_HANDLE hKey = NULL;
    bool ok = false;

    std::vector<BYTE> padded = plain;
    size_t pad = 16 - (padded.size() % 16);
    padded.insert(padded.end(), pad, (BYTE)pad);

    if (BCryptOpenAlgorithmProvider(&hAlg, BCRYPT_AES_ALGORITHM, NULL, 0) != 0) return false;
    if (BCryptSetProperty(hAlg, BCRYPT_CHAINING_MODE,
                          (PUCHAR)BCRYPT_CHAIN_MODE_CBC,
                          sizeof(BCRYPT_CHAIN_MODE_CBC), 0) != 0) {
        BCryptCloseAlgorithmProvider(hAlg, 0);
        return false;
    }
    if (BCryptGenerateSymmetricKey(hAlg, &hKey, NULL, 0,
                                   (PUCHAR)key.data(), (ULONG)key.size(), 0) != 0) {
        BCryptCloseAlgorithmProvider(hAlg, 0);
        return false;
    }

    ULONG cbOut = 0;
    if (BCryptEncrypt(hKey, (PUCHAR)padded.data(), (ULONG)padded.size(), NULL,
                      (PUCHAR)iv.data(), (ULONG)iv.size(), NULL, 0, &cbOut, 0) == 0) {
        outCt.resize(cbOut);
        ok = BCryptEncrypt(hKey, (PUCHAR)padded.data(), (ULONG)padded.size(), NULL,
                           (PUCHAR)iv.data(), (ULONG)iv.size(),
                           outCt.data(), (ULONG)outCt.size(), &cbOut, 0) == 0;
        outCt.resize(cbOut);
    }

    BCryptDestroyKey(hKey);
    BCryptCloseAlgorithmProvider(hAlg, 0);
    return ok;
}

static bool AesCbcDecrypt(const std::vector<BYTE>& key,
                          const std::vector<BYTE>& iv,
                          const std::vector<BYTE>& ct,
                          std::vector<BYTE>& outPlain) {
    BCRYPT_ALG_HANDLE hAlg = NULL;
    BCRYPT_KEY_HANDLE hKey = NULL;
    bool ok = false;

    if (ct.empty() || (ct.size() % 16) != 0) return false;

    if (BCryptOpenAlgorithmProvider(&hAlg, BCRYPT_AES_ALGORITHM, NULL, 0) != 0) return false;
    if (BCryptSetProperty(hAlg, BCRYPT_CHAINING_MODE,
                          (PUCHAR)BCRYPT_CHAIN_MODE_CBC,
                          sizeof(BCRYPT_CHAIN_MODE_CBC), 0) != 0) {
        BCryptCloseAlgorithmProvider(hAlg, 0);
        return false;
    }
    if (BCryptGenerateSymmetricKey(hAlg, &hKey, NULL, 0,
                                   (PUCHAR)key.data(), (ULONG)key.size(), 0) != 0) {
        BCryptCloseAlgorithmProvider(hAlg, 0);
        return false;
    }

    ULONG cbOut = 0;
    if (BCryptDecrypt(hKey, (PUCHAR)ct.data(), (ULONG)ct.size(), NULL,
                      (PUCHAR)iv.data(), (ULONG)iv.size(), NULL, 0, &cbOut, 0) == 0) {
        outPlain.resize(cbOut);
        ok = BCryptDecrypt(hKey, (PUCHAR)ct.data(), (ULONG)ct.size(), NULL,
                           (PUCHAR)iv.data(), (ULONG)iv.size(),
                           outPlain.data(), (ULONG)outPlain.size(), &cbOut, 0) == 0;
        outPlain.resize(cbOut);
    }

    BCryptDestroyKey(hKey);
    BCryptCloseAlgorithmProvider(hAlg, 0);

    if (ok && !outPlain.empty()) {
        BYTE pad = outPlain.back();
        if (pad >= 1 && pad <= 16 && pad <= outPlain.size()) {
            outPlain.resize(outPlain.size() - pad);
        } else {
            ok = false;
        }
    }
    return ok;
}

// ======================== RC4（旧版兼容） ========================

static std::vector<BYTE> Rc4Crypt(const std::vector<BYTE>& key, const std::vector<BYTE>& data) {
    std::vector<BYTE> out(data.size());
    if (key.empty()) return out;

    BYTE s[256];
    for (int i = 0; i < 256; i++) s[i] = (BYTE)i;
    int j = 0;
    for (int i = 0; i < 256; i++) {
        j = (j + s[i] + key[i % key.size()]) & 0xff;
        std::swap(s[i], s[j]);
    }
    int a = 0, b = 0;
    for (size_t n = 0; n < data.size(); n++) {
        a = (a + 1) & 0xff;
        b = (b + s[a]) & 0xff;
        std::swap(s[a], s[b]);
        out[n] = data[n] ^ s[(s[a] + s[b]) & 0xff];
    }
    return out;
}

// ======================== 信封封装 / 解封 ========================

struct EnvelopeData {
    bool        ok = false;
    std::string iv;
    std::string data;
    std::string tag;
};

static bool SealPayload(const std::string& plain, const std::string& aad, EnvelopeData& out) {
    std::vector<BYTE> pt = ToBytes(plain);

    if (ENC_MODE == "aes-256-gcm") {
        std::vector<BYTE> iv = RandomBytes(12);
        std::vector<BYTE> ct, tag;
        if (!AesGcmEncrypt(g_encKey, iv, pt, aad, ct, tag)) return false;
        out.iv   = B64Encode(iv);
        out.data = B64Encode(ct);
        out.tag  = B64Encode(tag);
        out.ok   = true;
        return true;
    }

    if (ENC_MODE == "aes-256-cbc-hmac-sha256") {
        std::vector<BYTE> iv = RandomBytes(16);
        std::vector<BYTE> ct;
        if (!AesCbcEncrypt(g_encKey, iv, pt, ct)) return false;
        out.iv   = B64Encode(iv);
        out.data = B64Encode(ct);
        out.tag  = HmacHex(g_macKey, aad + "|" + out.iv + "|" + out.data);
        out.ok   = true;
        return true;
    }

    if (ENC_MODE == "rc4-hmac-sha256") {
        std::vector<BYTE> rc4Key(g_encKey.begin(), g_encKey.begin() + 16);
        std::vector<BYTE> ct = Rc4Crypt(rc4Key, pt);
        out.iv   = "";
        out.data = B64Encode(ct);
        out.tag  = HmacHex(g_macKey, aad + "||" + out.data);
        out.ok   = true;
        return true;
    }

    return false;
}

static bool UnsealPayload(const std::string& ivB64, const std::string& dataB64,
                          const std::string& tag, const std::string& aad,
                          std::string& plainOut) {
    std::vector<BYTE> ct = B64Decode(dataB64);

    if (ENC_MODE == "aes-256-gcm") {
        std::vector<BYTE> iv  = B64Decode(ivB64);
        std::vector<BYTE> tagRaw = B64Decode(tag);
        std::vector<BYTE> pt;
        if (!AesGcmDecrypt(g_encKey, iv, ct, aad, tagRaw, pt)) return false;
        plainOut = ToStr(pt);
        return true;
    }

    if (ENC_MODE == "aes-256-cbc-hmac-sha256") {
        std::string expected = HmacHex(g_macKey, aad + "|" + ivB64 + "|" + dataB64);
        if (expected != tag) return false;
        std::vector<BYTE> iv = B64Decode(ivB64);
        std::vector<BYTE> pt;
        if (!AesCbcDecrypt(g_encKey, iv, ct, pt)) return false;
        plainOut = ToStr(pt);
        return true;
    }

    if (ENC_MODE == "rc4-hmac-sha256") {
        std::string expected = HmacHex(g_macKey, aad + "||" + dataB64);
        if (expected != tag) return false;
        std::vector<BYTE> rc4Key(g_encKey.begin(), g_encKey.begin() + 16);
        plainOut = ToStr(Rc4Crypt(rc4Key, ct));
        return true;
    }

    return false;
}

// ======================== JSON 工具 ========================

static std::string JsonEscape(const std::string& s) {
    std::string out;
    for (char c : s) {
        switch (c) {
            case '"':  out += "\\\""; break;
            case '\\': out += "\\\\"; break;
            case '\n': out += "\\n"; break;
            case '\r': out += "\\r"; break;
            case '\t': out += "\\t"; break;
            default:
                if ((unsigned char)c < 0x20) {
                    char buf[8];
                    snprintf(buf, sizeof(buf), "\\u%04x", (unsigned char)c);
                    out += buf;
                } else {
                    out += c;
                }
        }
    }
    return out;
}

static std::string JsonGetString(const std::string& json, const std::string& key) {
    std::string pattern = "\"" + key + "\"";
    size_t pos = json.find(pattern);
    if (pos == std::string::npos) return "";

    pos = json.find(':', pos + pattern.size());
    if (pos == std::string::npos) return "";
    pos++;
    while (pos < json.size() && (json[pos] == ' ' || json[pos] == '\t' ||
           json[pos] == '\n' || json[pos] == '\r')) pos++;
    if (pos >= json.size()) return "";

    if (json[pos] == '"') {
        pos++;
        std::string result;
        while (pos < json.size() && json[pos] != '"') {
            if (json[pos] == '\\' && pos + 1 < json.size()) {
                pos++;
                switch (json[pos]) {
                    case 'n': result += '\n'; break;
                    case 't': result += '\t'; break;
                    case 'r': result += '\r'; break;
                    case '"': result += '"'; break;
                    case '\\': result += '\\'; break;
                    case '/': result += '/'; break;
                    default: result += json[pos]; break;
                }
            } else {
                result += json[pos];
            }
            pos++;
        }
        return result;
    }

    size_t start = pos;
    while (pos < json.size() && json[pos] != ',' && json[pos] != '}' &&
           json[pos] != ']' && json[pos] != ' ' && json[pos] != '\n') pos++;
    return json.substr(start, pos - start);
}

static int JsonGetInt(const std::string& json, const std::string& key) {
    std::string val = JsonGetString(json, key);
    if (val.empty()) return 0;
    try { return std::stoi(val); } catch (...) { return 0; }
}

// ======================== HTTP ========================

struct HttpResponse {
    int         statusCode = 0;
    std::string body;
    bool        ok = false;
};

static HttpResponse HttpPostRaw(const std::wstring& path, const std::string& body,
                                const std::wstring& contentType) {
    HttpResponse res;

    HINTERNET hSession = WinHttpOpen(L"TpsnoClient/2.0",
        WINHTTP_ACCESS_TYPE_DEFAULT_PROXY, WINHTTP_NO_PROXY_NAME, WINHTTP_NO_PROXY_BYPASS, 0);
    if (!hSession) return res;

    HINTERNET hConnect = WinHttpConnect(hSession, SERVER_HOST, (USHORT)SERVER_PORT, 0);
    if (!hConnect) { WinHttpCloseHandle(hSession); return res; }

    DWORD flags = USE_HTTPS ? WINHTTP_FLAG_SECURE : 0;
    HINTERNET hRequest = WinHttpOpenRequest(hConnect, L"POST", path.c_str(),
        nullptr, WINHTTP_NO_REFERER, WINHTTP_DEFAULT_ACCEPT_TYPES, flags);
    if (!hRequest) { WinHttpCloseHandle(hConnect); WinHttpCloseHandle(hSession); return res; }

    DWORD secFlags = SECURITY_FLAG_IGNORE_UNKNOWN_CA |
                     SECURITY_FLAG_IGNORE_CERT_DATE_INVALID |
                     SECURITY_FLAG_IGNORE_CERT_CN_INVALID;
    WinHttpSetOption(hRequest, WINHTTP_OPTION_SECURITY_FLAGS, &secFlags, sizeof(secFlags));

    std::wstring headers = L"Content-Type: " + contentType + L"\r\nAccept: application/json\r\n";

    BOOL sent = WinHttpSendRequest(hRequest, headers.c_str(), (DWORD)-1,
        (LPVOID)body.c_str(), (DWORD)body.size(), (DWORD)body.size(), 0);
    if (!sent) {
        WinHttpCloseHandle(hRequest); WinHttpCloseHandle(hConnect); WinHttpCloseHandle(hSession);
        return res;
    }

    if (!WinHttpReceiveResponse(hRequest, nullptr)) {
        WinHttpCloseHandle(hRequest); WinHttpCloseHandle(hConnect); WinHttpCloseHandle(hSession);
        return res;
    }

    DWORD statusCode = 0, size = sizeof(statusCode);
    WinHttpQueryHeaders(hRequest,
        WINHTTP_QUERY_STATUS_CODE | WINHTTP_QUERY_FLAG_NUMBER,
        WINHTTP_HEADER_NAME_BY_INDEX, &statusCode, &size, WINHTTP_NO_HEADER_INDEX);
    res.statusCode = (int)statusCode;

    DWORD bytesAvailable = 0;
    while (WinHttpQueryDataAvailable(hRequest, &bytesAvailable) && bytesAvailable > 0) {
        std::vector<char> buf(bytesAvailable + 1, 0);
        DWORD bytesRead = 0;
        if (!WinHttpReadData(hRequest, buf.data(), bytesAvailable, &bytesRead)) break;
        res.body.append(buf.data(), bytesRead);
    }

    res.ok = true;
    WinHttpCloseHandle(hRequest);
    WinHttpCloseHandle(hConnect);
    WinHttpCloseHandle(hSession);
    return res;
}

static HttpResponse HttpPostJson(const std::wstring& path, const std::string& json) {
    return HttpPostRaw(path, json, L"application/json; charset=utf-8");
}

// ======================== 加密请求 / 解密响应 ========================

static bool SecureRequest(const std::wstring& path,
                          const std::string& action,
                          const std::vector<std::pair<std::string, std::string>>& fields,
                          std::string& plainResponse) {
    // 1) 构造业务 JSON
    std::string payload = "{\"action\":\"" + JsonEscape(action) + "\"";
    for (const auto& kv : fields) {
        payload += ",\"" + JsonEscape(kv.first) + "\":\"" + JsonEscape(kv.second) + "\"";
    }
    payload += "}";

    // 2) 构造信封
    long long ts = (long long)time(nullptr);
    std::string nonce = BytesToHex(RandomBytes(16));
    std::string aad = APP_ID + "|" + ENC_MODE + "|" + std::to_string(ts) + "|" + nonce;

    EnvelopeData sealed;
    if (!SealPayload(payload, aad, sealed)) {
        std::cerr << "[加密] 本地加密失败，请检查 ENC_MODE 是否为 "
                  << ENC_MODE << "\n";
        return false;
    }

    std::string canon = APP_ID + "|" + ENC_MODE + "|" + std::to_string(ts) + "|" +
                        nonce + "|" + sealed.iv + "|" + sealed.data;
    std::string sig = HmacHex(g_macKey, canon);

    std::string envelope = "{\"app_id\":\"" + JsonEscape(APP_ID) +
        "\",\"enc\":\"" + JsonEscape(ENC_MODE) +
        "\",\"ts\":" + std::to_string(ts) +
        ",\"nonce\":\"" + nonce +
        "\",\"iv\":\"" + sealed.iv +
        "\",\"data\":\"" + sealed.data +
        "\",\"tag\":\"" + sealed.tag +
        "\",\"sig\":\"" + sig + "\"}";

    // 3) 发送
    HttpResponse res = HttpPostJson(path, envelope);
    if (!res.ok) {
        std::cerr << "[网络] 请求失败\n";
        return false;
    }

    // 4) 解响应信封
    std::string respNonce = JsonGetString(res.body, "nonce");
    std::string respEnc   = JsonGetString(res.body, "enc");
    std::string respApp   = JsonGetString(res.body, "app_id");
    std::string respIv    = JsonGetString(res.body, "iv");
    std::string respData  = JsonGetString(res.body, "data");
    std::string respTag   = JsonGetString(res.body, "tag");
    std::string respSig   = JsonGetString(res.body, "sig");
    std::string respTsStr = JsonGetString(res.body, "ts");

    if (respEnc.empty() || respSig.empty() || respData.empty()) {
        // 服务端返回了明文（例如签名失败/应用未启用强制加密时的错误提示）
        plainResponse = res.body;
        return true;
    }

    if (respApp != APP_ID || respEnc != ENC_MODE) {
        std::cerr << "[安全] 响应应用/算法不匹配，已丢弃\n";
        return false;
    }

    long long respTs = 0;
    try { respTs = std::stoll(respTsStr); } catch (...) { respTs = 0; }
    if (respTs == 0 || std::llabs((long long)time(nullptr) - respTs) > 300) {
        std::cerr << "[安全] 响应时间戳超出窗口，已丢弃\n";
        return false;
    }

    std::string respCanon = APP_ID + "|" + ENC_MODE + "|" + std::to_string(respTs) + "|" +
                            respNonce + "|" + respIv + "|" + respData;
    std::string expected = HmacHex(g_macKey, respCanon);
    if (expected != respSig) {
        std::cerr << "[安全] 响应签名校验失败，已丢弃\n";
        return false;
    }

    std::string respAad = APP_ID + "|" + ENC_MODE + "|" + std::to_string(respTs) + "|" +
                          respNonce + "|" + nonce;
    if (!UnsealPayload(respIv, respData, respTag, respAad, plainResponse)) {
        std::cerr << "[安全] 响应解密失败，已丢弃\n";
        return false;
    }
    return true;
}

// ======================== 业务接口 ========================

struct AppInfo {
    bool        ok = false;
    std::string announcement;
    std::string version;
    bool        forceUpdate = false;
    bool        freeMode = false;
    std::string message;
};

static AppInfo ApiGetInfo() {
    AppInfo info;
    std::string plain;
    if (!SecureRequest(L"/api/validate.php", "get_info", {}, plain)) {
        info.message = "加密通讯失败（请检查密钥与加密方式）";
        return info;
    }

    int code = JsonGetInt(plain, "code");
    if (code != 200) {
        info.message = JsonGetString(plain, "message");
        if (info.message.empty()) info.message = "获取应用信息失败 (code=" + std::to_string(code) + ")";
        return info;
    }

    info.ok           = true;
    info.announcement = JsonGetString(plain, "announcement");
    info.version      = JsonGetString(plain, "version");
    info.forceUpdate  = (JsonGetString(plain, "force_update") == "1" ||
                         JsonGetString(plain, "force_update") == "true");
    info.freeMode     = (JsonGetString(plain, "free_mode") == "1" ||
                         JsonGetString(plain, "free_mode") == "true");
    return info;
}

struct LoginResult {
    bool        success = false;
    int         userId = 0;
    std::string token;
    std::string message;
};

static LoginResult ApiLogin(const std::string& username, const std::string& password) {
    LoginResult r;
    std::string plain;

    // 账号密码同样走 v2 加密信封，网络层看不到登录明文
    if (!SecureRequest(L"/api/login.php", "login",
                       {{"username", username}, {"password", password}}, plain)) {
        r.message = "加密通讯失败（签名/密钥/时间校验未通过）";
        return r;
    }

    int code = JsonGetInt(plain, "code");
    if (code != 200) {
        r.message = JsonGetString(plain, "message");
        if (r.message.empty()) r.message = "登录失败，code=" + std::to_string(code);
        return r;
    }

    size_t dataPos = plain.find("\"data\"");
    std::string dataSection = (dataPos != std::string::npos) ? plain.substr(dataPos) : plain;
    r.userId  = JsonGetInt(dataSection, "user_id");
    r.token   = JsonGetString(dataSection, "api_token");
    r.success = (r.userId > 0 && !r.token.empty());
    if (!r.success) r.message = "登录返回数据异常";
    return r;
}

struct ValidateResult {
    bool        success = false;
    std::string message;
};

static ValidateResult ApiValidate(const std::string& action) {
    ValidateResult r;

    std::vector<std::pair<std::string, std::string>> fields;
    fields.push_back({"device_id", GetDeviceId()});
    if (g_mode == AuthMode::CARD) {
        fields.push_back({"card", g_card});
    } else {
        fields.push_back({"user_id", std::to_string(g_userId)});
    }

    std::string plain;
    if (!SecureRequest(L"/api/validate.php", action, fields, plain)) {
        r.message = "加密通讯失败（签名/密钥/时间校验未通过）";
        return r;
    }

    int code = JsonGetInt(plain, "code");
    r.success = (code == 200);
    r.message = JsonGetString(plain, "message");
    if (r.message.empty()) r.message = "服务器返回异常 (code=" + std::to_string(code) + ")";
    return r;
}

static int CompareVersions(const std::string& a, const std::string& b) {
    std::vector<int> va, vb;
    std::stringstream ssa(a), ssb(b);
    std::string seg;
    while (std::getline(ssa, seg, '.')) {
        try { va.push_back(std::stoi(seg)); } catch (...) { va.push_back(0); }
    }
    while (std::getline(ssb, seg, '.')) {
        try { vb.push_back(std::stoi(seg)); } catch (...) { vb.push_back(0); }
    }
    size_t n = (std::max)(va.size(), vb.size());
    for (size_t i = 0; i < n; i++) {
        int na = (i < va.size()) ? va[i] : 0;
        int nb = (i < vb.size()) ? vb[i] : 0;
        if (na != nb) return na - nb;
    }
    return 0;
}

static bool IsExpiredMessage(const std::string& msg) {
    return msg.find("过期") != std::string::npos ||
           msg.find("expire") != std::string::npos;
}

static bool IsCardNotFoundMessage(const std::string& msg) {
    return msg.find("卡密无效") != std::string::npos ||
           msg.find("卡密不存在") != std::string::npos ||
           msg.find("不存在") != std::string::npos;
}

// ======================== 心跳 ========================

static void HeartbeatThread() {
    std::cout << "[心跳] 已启动，间隔 " << HEARTBEAT_INTERVAL << " 秒\n";
    int failCount = 0;
    const int MAX_FAIL = 3;

    while (!g_shouldExit && g_verified) {
        for (int i = 0; i < HEARTBEAT_INTERVAL && !g_shouldExit; i++) {
            std::this_thread::sleep_for(std::chrono::seconds(1));
        }
        if (g_shouldExit || !g_verified) break;

        std::cout << "[心跳] 发送加密心跳...\n";
        ValidateResult r = ApiValidate("heartbeat");

        if (r.success) {
            std::cout << "[心跳] 成功: " << r.message << "\n";
            failCount = 0;
            continue;
        }

        failCount++;
        std::cerr << "[心跳] 失败(" << failCount << "/" << MAX_FAIL << "): " << r.message << "\n";

        if (IsExpiredMessage(r.message) || IsCardNotFoundMessage(r.message) ||
            r.message.find("卡密") != std::string::npos ||
            r.message.find("设备") != std::string::npos ||
            r.message.find("VIP") != std::string::npos) {
            std::cerr << "[心跳] 凭证异常，程序退出。\n";
            g_shouldExit = true;
            g_verified = false;
            break;
        }
        if (failCount >= MAX_FAIL) {
            std::cerr << "[心跳] 连续失败，程序退出。\n";
            g_shouldExit = true;
            g_verified = false;
            break;
        }
    }
    std::cout << "[心跳] 线程结束。\n";
}

// ======================== 主流程 ========================

int main() {
    std::cout << "========================================\n";
    std::cout << "  Tpsno 加密通讯客户端示例\n";
    std::cout << "  协议版本: v2  加密方式: " << ENC_MODE << "\n";
    std::cout << "  客户端版本: " << CLIENT_VERSION << "\n";
    std::cout << "========================================\n\n";

    DeriveKeys();
    if (g_encKey.empty() || g_macKey.empty()) {
        std::cerr << "[启动] 密钥派生失败，请检查 APP_ID / APP_SECRET\n";
        return 1;
    }

    std::cout << "[启动] 正在获取应用信息（加密请求）...\n";
    AppInfo appInfo = ApiGetInfo();
    if (!appInfo.ok) {
        std::cerr << "[启动] " << appInfo.message << "\n";
        return 1;
    }

    std::cout << "\n┌────────── 公告 ──────────\n";
    if (appInfo.announcement.empty()) {
        std::cout << "│ 暂无公告\n";
    } else {
        std::istringstream iss(appInfo.announcement);
        std::string line;
        while (std::getline(iss, line)) std::cout << "│ " << line << "\n";
    }
    std::cout << "└──────────────────────────\n\n";

    bool needUpdate = (CompareVersions(CLIENT_VERSION, appInfo.version) < 0);
    if (needUpdate) {
        if (appInfo.forceUpdate) {
            std::cerr << "[强制更新] 检测到新版本 " << appInfo.version
                      << "，请前往 " << DOWNLOAD_URL << "\n";
            return 1;
        }
        std::cout << "[更新提示] 发现新版本 " << appInfo.version
                  << "，下载地址: " << DOWNLOAD_URL << "\n";
    }

    if (appInfo.freeMode) {
        std::cout << "[免费模式] 无需验证，直接进入程序。\n";
        g_verified = true;
        while (!g_shouldExit) {
            std::this_thread::sleep_for(std::chrono::seconds(1));
        }
        return 0;
    }

    std::cout << "请选择验证方式:\n  1. 卡密验证\n  2. 账号登录验证\n请输入 (1/2): ";
    int choice = 0;
    std::cin >> choice;
    std::cin.ignore();

    if (choice == 1) {
        g_mode = AuthMode::CARD;
        std::cout << "请输入卡密: ";
        std::getline(std::cin, g_card);
        if (g_card.empty()) {
            std::cerr << "卡密不能为空，程序退出。\n";
            return 1;
        }
    } else if (choice == 2) {
        g_mode = AuthMode::ACCOUNT;
        std::cout << "请输入用户名: ";
        std::getline(std::cin, g_username);
        std::cout << "请输入密码: ";
        std::getline(std::cin, g_password);
        if (g_username.empty() || g_password.empty()) {
            std::cerr << "用户名和密码不能为空，程序退出。\n";
            return 1;
        }
        std::cout << "[登录] 正在登录...\n";
        LoginResult lr = ApiLogin(g_username, g_password);
        if (!lr.success) {
            std::cerr << "[登录] 失败: " << lr.message << "\n";
            return 1;
        }
        g_userId   = lr.userId;
        g_apiToken = lr.token;
        std::cout << "[登录] 成功! user_id=" << g_userId << "\n";
    } else {
        std::cerr << "无效选择，程序退出。\n";
        return 1;
    }

    std::cout << "\n[验证] 正在发送加密验证请求...\n";
    ValidateResult vr = ApiValidate("validate");
    if (!vr.success) {
        std::cerr << "[验证] 失败: " << vr.message << "\n";
        return 1;
    }

    std::cout << "[验证] 成功: " << vr.message << "\n";
    g_verified = true;

    std::thread hbThread(HeartbeatThread);
    hbThread.detach();

    std::cout << "\n========================================\n";
    std::cout << "  验证通过，程序进入主循环\n";
    std::cout << "  (加密心跳每 " << HEARTBEAT_INTERVAL << " 秒一次)\n";
    std::cout << "========================================\n\n";

    while (!g_shouldExit) {
        std::this_thread::sleep_for(std::chrono::seconds(1));
        if (!g_verified) {
            std::cerr << "[主循环] 验证状态失效，程序退出。\n";
            break;
        }
        // 在这里放你的业务逻辑
    }

    g_shouldExit = true;
    std::cout << "\n程序已退出。\n";
    return 0;
}
