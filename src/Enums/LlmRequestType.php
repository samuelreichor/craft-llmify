<?php

namespace SamuelReichor\Llmify\Enums;

enum LlmRequestType: string
{
    case Direct = 'direct';
    case Negotiated = 'negotiated';
}
