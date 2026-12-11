$ErrorActionPreference = 'Stop'
$taskBackend = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))
Push-Location -LiteralPath $taskBackend
$taskId = [Guid]::NewGuid().ToString('N')
$taskContainer = 'kokontozai-concurrency-' + $taskId
$taskDirectory = '/tmp/' + $taskContainer
$taskExit = 1
try {
    $taskApp = docker compose ps -q app
    if ($LASTEXITCODE -ne 0 -or !$taskApp) { throw 'Start the backend app container first.' }
    $taskNetworks = docker inspect --format '{{json .NetworkSettings.Networks}}' $taskApp | ConvertFrom-Json
    $taskNetwork = @($taskNetworks.PSObject.Properties.Name)[0]
    if (!$taskNetwork) { throw 'Backend Docker network was not found.' }
    docker run -d --name $taskContainer --network $taskNetwork --network-alias $taskContainer `
        -e MYSQL_ROOT_PASSWORD=concurrency-root-password -e MYSQL_DATABASE=moyattou_test `
        -e MYSQL_USER=moyattou -e MYSQL_PASSWORD=concurrency-only-password `
        'mysql:8.0.46@sha256:7dcddc01f13bab2f15cde676d44d01f61fc9f99fe7785e86196dfc07d358ae2b' `
        --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci --default-time-zone=+09:00
    if ($LASTEXITCODE -ne 0) { throw 'Could not create the temporary database container.' }
    $taskReady = $false
    for ($taskAttempt = 0; $taskAttempt -lt 60; $taskAttempt++) {
        docker exec $taskContainer sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=TCP -h127.0.0.1 -u"$MYSQL_USER" moyattou_test -e "SELECT 1"' 2>$null | Out-Null
        if ($LASTEXITCODE -eq 0) { $taskReady = $true; break }
        Start-Sleep -Seconds 1
    }
    if (!$taskReady) { throw 'Temporary MySQL startup timed out.' }
    Write-Output "Concurrency database: $taskContainer; storage: $taskDirectory"
    docker compose exec -T -e APP_ENV=testing -e "CONCURRENCY_DB_HOST=$taskContainer" -e "CONCURRENCY_RUN_DIR=$taskDirectory" `
        app vendor/bin/phpunit tests/Concurrency/BusinessConcurrencyTest.php --testdox
    $taskExit = $LASTEXITCODE
} finally {
    docker compose exec -T app php tests/Concurrency/cleanup.php $taskDirectory
    if ($LASTEXITCODE -ne 0) { $taskExit = 1 }
    docker rm -fv $taskContainer
    if ($LASTEXITCODE -ne 0) { $taskExit = 1 }
    Pop-Location
}
exit $taskExit
