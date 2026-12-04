$ErrorActionPreference = "Stop"

$bytes = New-Object byte[] 32
$random = [Security.Cryptography.RandomNumberGenerator]::Create()
try {
    $random.GetBytes($bytes)
}
finally {
    $random.Dispose()
}
$key = "base64:$([Convert]::ToBase64String($bytes))"
$path = Join-Path (Get-Location) ".env.docker"
$content = [IO.File]::ReadAllText($path)
$content = $content.Replace(
    "APP_KEY=base64:SHOULD_BE_GENERATED",
    "APP_KEY=$key"
)
[IO.File]::WriteAllText($path, $content)
