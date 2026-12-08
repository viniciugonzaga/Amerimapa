<?php

namespace App\Support;

/**
 * Áudios do jogo servidos pela web (mapa digital).
 * Os mesmos arquivos do cartão microSD do DFPlayer ficam em public/audio:
 *   public/audio/mp3/0001.mp3 ... 0005.mp3   feedback (acerto, erro, tempo, tente de novo, pulou)
 *   public/audio/mp3/0100.mp3 em diante      narração de cada pergunta (questions.audio_path)
 *   public/audio/curiosidades/BR-BA.mp3      narração da curiosidade (código iso da região)
 * Enquanto o arquivo não existir, a API devolve audioUrl = null e a tela mostra
 * "Áudio ainda em processamento, leia a legenda para resolver a pergunta."
 */
final class Audio
{
    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        $path = ltrim(str_replace(['..', '\\'], ['', '/'], $path), '/');

        return is_file(public_path('audio/'.$path)) ? asset('audio/'.$path) : null;
    }

    public static function curiosity(?string $iso): ?string
    {
        return $iso ? self::url('curiosidades/'.$iso.'.mp3') : null;
    }
}
