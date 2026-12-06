param([Parameter(Mandatory = $true)][ValidatePattern('^COM\d+$')][string]$Port)
$ErrorActionPreference = 'Stop'
# Close PowerChute and disable the Symcon Serial Port first; only one owner per port.
$serial = [System.IO.Ports.SerialPort]::new($Port, 2400, [System.IO.Ports.Parity]::None, 8, [System.IO.Ports.StopBits]::One)
$serial.ReadTimeout = 3000
$serial.WriteTimeout = 3000
$serial.NewLine = "`r"
$serial.DtrEnable = $true
$serial.RtsEnable = $false
$result = [ordered]@{ Port = $Port; BaudRate = 2400; Responses = [ordered]@{} }
try {
    $serial.Open()
    foreach ($query in @('QPI', 'QGS', 'QMOD', 'QBV')) {
        $serial.DiscardInBuffer()
        $serial.Write($query + "`r")
        $response = $serial.ReadLine().Trim("`n")
        $result.Responses[$query] = $response
        if ($query -eq 'QPI' -and $response -ne '(PI01') {
            throw 'Die USV meldet kein PI01-Protokoll. Weitere Abfragen werden nicht ausgefuehrt.'
        }
    }
    $result | ConvertTo-Json -Depth 4
} finally {
    if ($serial.IsOpen) { $serial.Close() }
    $serial.Dispose()
}
