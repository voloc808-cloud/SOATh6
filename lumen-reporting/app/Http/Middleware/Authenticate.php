<?php
namespace App\Http\Middleware;

use Closure;

class Authenticate
{
    public function handle($request, Closure $next)
    {
        $header = $request->header('Authorization', '');
        if (!preg_match('/^Bearer\s+(.+)$/i', $header, $match)) {
            return response()->json(['error' => 'Missing Bearer token'], 401);
        }
        try {
            if (env('AUTH_SERVICE_URL')) {
                $url = rtrim(env('AUTH_SERVICE_URL'), '/').'/'.ltrim(env('AUTH_VERIFY_PATH', '/auth/verify'), '/');
                $curl = curl_init($url);
                curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5,
                    CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$match[1], 'Accept: application/json']]);
                $body = curl_exec($curl);
                $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
                curl_close($curl);
                $claims = is_string($body) ? json_decode($body, true) : null;
                if ($body === false || $status < 200 || $status >= 300
                    || (is_array($claims) && (($claims['valid'] ?? true) === false || ($claims['authenticated'] ?? true) === false))) {
                    return response()->json(['error' => 'Token rejected by authentication service'], 401);
                }
            } else {
                $secret = env('AUTH_JWT_SECRET');
                if (!$secret || str_starts_with($secret, 'replace-with-')) return response()->json(['error' => 'Configure authentication in lumen-reporting/.env'], 503);
                $this->verifyHs256($match[1], $secret);
            }
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Invalid or expired token'], 401);
        }
        return $next($request);
    }

    private function verifyHs256($token, $secret)
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) throw new \RuntimeException('Malformed JWT');
        [$headerPart, $payloadPart, $signaturePart] = $parts;
        $decode = static function ($part) {
            $decoded = base64_decode(strtr($part, '-_', '+/').str_repeat('=', (4 - strlen($part) % 4) % 4), true);
            if ($decoded === false) throw new \RuntimeException('Malformed JWT');
            return $decoded;
        };
        $header = json_decode($decode($headerPart), true);
        $claims = json_decode($decode($payloadPart), true);
        if (!is_array($header) || ($header['alg'] ?? null) !== 'HS256' || !is_array($claims)) {
            throw new \RuntimeException('Unsupported JWT');
        }
        $expected = hash_hmac('sha256', $headerPart.'.'.$payloadPart, $secret, true);
        if (!hash_equals($expected, $decode($signaturePart))) throw new \RuntimeException('Invalid JWT signature');
        $now = time();
        if (isset($claims['exp']) && $now >= (int)$claims['exp']) throw new \RuntimeException('Expired JWT');
        if (isset($claims['nbf']) && $now < (int)$claims['nbf']) throw new \RuntimeException('JWT is not active');
        return $claims;
    }
}
