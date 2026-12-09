    /** Tokenization has already validated the digits for the selected radix. */
    public function literal_value(token_list $tokens, uint32 $start, uint32 $digits): int
    {
        $negative = $tokens->tokens[(int)$start]->kind === token_kind::minus;
        $text = strtolower($tokens->text_at((int)$digits));
        $prefix = substr($text, 0, 2);
        $first = 0;
        $radix = 10;
        $bound = $negative ? "@min_decimal@" : "@max_decimal@";
        if ($prefix === "0x") {
            $first = 2;
            $radix = 16;
            $bound = $negative ? "@min_hex@" : "@max_hex@";
        } else if ($prefix === "0o") {
            $first = 2;
            $radix = 8;
            $bound = $negative ? "@min_octal@" : "@max_octal@";
        }
        $length = strlen($text);
        while ($first < $length && substr($text, $first, 1) === "0") { ++$first; }
        $length_without_zeroes = $length - $first;
        if ($length_without_zeroes > strlen($bound) || ($length_without_zeroes === strlen($bound) && substr($text, $first) > $bound)) {
            throw new diagnostic($tokens->source, $tokens->tokens[(int)$start]->offset, "Integer literal is outside int64 range");
        }
        $value = 0;
        for ($i = $first; $i < $length; ++$i) {
            $c = (int)$text[$i];
            $digit = $c <= 57 ? $c - 48 : $c - 87;
            $value = $value * $radix - $digit;
        }
        return $negative ? $value : -$value;
    }
