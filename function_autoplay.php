<?php
/**
 * function_autoplay.php
 *
 * 自動再生プログラム (設定の「自動再生プログラム」autoplay_exec) の開始・停止・状態。
 * Windows で「karaokeautorun」という題のウィンドウとして動かし、その題で見つけて止める。
 * Web の自動起動プログラム制御 (autoplayctrl.php) と /api/autoplay.php で共用する。
 */

/** 自動再生プログラムを止める */
function stopautoplay()
{
    exec('taskkill /FI "WINDOWTITLE eq karaokeautorun*"');
}

/** 自動再生プログラムを起動する (動いていなければ) */
function startautoplay()
{
    if (checkautoplay() == 0) {
        global $config_ini;
        $execcmd = 'start "karaokeautorun" ' . urldecode($config_ini['autoplay_exec']);
        exec($execcmd);
    }
}

/** 自動再生プログラムのウィンドウの数 (0 なら止まっている) */
function checkautoplay()
{
    exec('tasklist /FI "WINDOWTITLE eq karaokeautorun*" | find /c ".exe"', $psresult);
    return (int)($psresult[0] ?? 0);
}

/** 動いていれば止める */
function stopautoplaywithcheck()
{
    if (checkautoplay() != 0) {
        stopautoplay();
    }
}

/** この環境で自動再生を使えるか (Windows で、自動再生プログラムが設定されている) */
function autoplay_available($config_ini)
{
    $is_windows = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
    return $is_windows && trim(urldecode((string)($config_ini['autoplay_exec'] ?? ''))) !== '';
}

/**
 * 自動再生を始める。Web と同じく、自分自身 (autoplayctrl.php?karaokeautorunaction=start_exec) を
 * 短い待ち時間で呼んで起動させる (起動したプログラムに、この要求が引きずられないように)。
 */
function autoplay_request_start()
{
    $org_timeout = ini_get('default_socket_timeout');
    ini_set('default_socket_timeout', 3);
    @file_get_contents('http://localhost/autoplayctrl.php?karaokeautorunaction=start_exec');
    ini_set('default_socket_timeout', $org_timeout);
}
