param(
    [string]$BaseUrl = "http://127.0.0.1:8000",
    [int]$TvClients = 10,
    [int]$OnlineClients = 100
)

function Measure-ParallelRequests {
    param(
        [string]$Name,
        [string]$Url,
        [int]$Count
    )

    Write-Host "`n=== Menguji $Name ($Count request paralel ke $Url) ===" -ForegroundColor Cyan
    $jobs = @()
    for ($i = 1; $i -le $Count; $i++) {
        $jobs += Start-Job -ScriptBlock {
            param($targetUrl)
            $sw = [System.Diagnostics.Stopwatch]::StartNew()
            try {
                $resp = Invoke-WebRequest -Uri $targetUrl -UseBasicParsing -TimeoutSec 15
                $sw.Stop()
                [PSCustomObject]@{ Status = $resp.StatusCode; Ms = $sw.ElapsedMilliseconds; Error = $null }
            } catch {
                $sw.Stop()
                [PSCustomObject]@{ Status = 0; Ms = $sw.ElapsedMilliseconds; Error = $_.Exception.Message }
            }
        } -ArgumentList $Url
    }

    $results = $jobs | Wait-Job | Receive-Job
    $jobs | Remove-Job

    $ok = $results | Where-Object { $_.Status -eq 200 }
    $err = $results | Where-Object { $_.Status -ne 200 }
    $sorted = ($ok | Select-Object -ExpandProperty Ms | Sort-Object)

    if ($sorted.Count -gt 0) {
        $avg = [math]::Round(($sorted | Measure-Object -Average).Average, 2)
        $min = $sorted[0]
        $max = $sorted[-1]
        $p95Index = [math]::Floor($sorted.Count * 0.95)
        if ($p95Index -ge $sorted.Count) { $p95Index = $sorted.Count - 1 }
        $p95 = $sorted[$p95Index]
        Write-Host "Sukses: $($ok.Count)/$Count | Gagal: $($err.Count)" -ForegroundColor Green
        Write-Host "Latency (ms) -> Min: $min | Avg: $avg | p95: $p95 | Max: $max"
    } else {
        Write-Host "Semua request gagal ($($err.Count)/$Count)." -ForegroundColor Red
    }
}

Measure-ParallelRequests -Name "Layar TV Polling (/tv/data)" -Url "$BaseUrl/tv/data?since=0" -Count $TvClients
Measure-ParallelRequests -Name "Halaman Pemohon Publik (/)" -Url "$BaseUrl/" -Count $OnlineClients
