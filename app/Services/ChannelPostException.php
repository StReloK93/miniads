<?php

namespace App\Services;

use RuntimeException;

/** Telegram kanal postini qabul qilmadi (huquq yo'q, format xato, aloqa uzildi...) */
class ChannelPostException extends RuntimeException
{
}
