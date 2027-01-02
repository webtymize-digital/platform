<?php

namespace Modules\Crm\Support;

/** İçe aktarmada tek satırın neden alınamadığını anlatan hata; diğer satırlar işlenmeye devam eder. */
class RowError extends \RuntimeException {}
