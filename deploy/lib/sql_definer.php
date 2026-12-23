<?php

declare(strict_types=1);

/*
 * RivetMSP - names the importing account as the owner of the views, triggers, routines and events of a dump. A backup names the database account of
 * the server it came from, and creating an object for another account needs a right the application's account does not have.
 *
 * The dump is split into statements by a small tokenizer that knows strings, backtick names, comments, executable comments (/*!NNNNN ... ) and
 * DELIMITER, so nothing inside quoted data or a body is taken for a statement header. Every other byte of the file is kept. The result is judged by
 * sql_dump_filter.php like any dump before it is imported.
 */

const RIVET_SQL_OBJECT_TYPES = ['TABLE', 'VIEW', 'TRIGGER', 'PROCEDURE', 'FUNCTION', 'EVENT'];
/** Significant tokens kept from the start of a statement: enough for any CREATE / DROP / INSERT header. */
const RIVET_SQL_HEAD = 64;

/**
 * Splits a dump. Every yielded piece is ['sql' => exact bytes, 'delimiter' => the closing delimiter ('' when none), 'head' => tokens,
 * 'rows' => number of VALUES tuples]. 'head' is empty for a piece that holds no statement (a DELIMITER line, trailing comments). Joining every
 * 'sql' gives the input back. A token is [type, text, start, end]: type 'w' word, 'q' backtick name, 's' string, 'p' punctuation.
 *
 * @param resource $fh
 */
function rivetSqlStatements($fh): Generator
{
    $delimiter = ';';
    $sql = '';
    $head = [];
    $quote = '';          // the open quote character, or '/*' inside a block comment
    $quoteStart = 0;
    $executable = 0;      // inside "/*! ... */": its content is SQL
    $values = false;      // past VALUES of an INSERT
    $depth = 0;
    $rows = 0;
    $word = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_$' . implode('', array_map('chr', range(128, 255)));
    $add = static function (string $type, string $text, int $start) use (&$head): void {
        if (count($head) < RIVET_SQL_HEAD) {
            $head[] = [$type, $text, $start, $start + strlen($text)];
        }
    };

    while (($line = fgets($fh)) !== false) {
        if ($quote === '' && !$head && preg_match('/^[ \t]*DELIMITER[ \t]+(\S+)\s*$/i', $line, $m)) {
            yield ['sql' => $sql . $line, 'delimiter' => '', 'head' => [], 'rows' => 0];
            [$sql, $delimiter] = ['', $m[1]];
            continue;
        }
        $length = strlen($line);
        $from = 0;                       // first byte of $line not yet appended to $sql
        $base = strlen($sql);            // offset of $line[$from] in $sql
        $i = 0;
        while ($i < $length) {
            if ($quote === '/*') {
                $end = strpos($line, '*/', $i);
                if ($end === false) {
                    break;
                }
                [$quote, $i] = ['', $end + 2];
                continue;
            }
            if ($quote !== '') {
                $i += strcspn($line, $quote === '`' ? '`' : $quote . '\\', $i);
                if ($i >= $length) {
                    break;
                }
                if ($line[$i] === '\\' || ($line[$i + 1] ?? '') === $quote) {   // escaped or doubled quote
                    $i += 2;
                    continue;
                }
                $i++;
                if (count($head) < RIVET_SQL_HEAD) {
                    $text = substr($sql . substr($line, $from, $i - $from), $quoteStart);
                    $add($quote === '`' ? 'q' : 's', $text, $quoteStart);
                }
                $quote = '';
                continue;
            }

            $keyword = $head ? strtoupper($head[0][1]) : '';
            $insert = $keyword === 'INSERT' || $keyword === 'REPLACE';
            // Past the header only quotes, comments, the delimiter (and the parentheses of VALUES) matter: jump to the next of them.
            if (count($head) >= RIVET_SQL_HEAD && (!$insert || $values)) {
                $i += strcspn($line, "'\"`-#/*" . $delimiter[0] . ($values ? '()' : ''), $i);
                if ($i >= $length) {
                    break;
                }
            }
            $c = $line[$i];
            $at = $base + $i - $from;
            if (ctype_space($c)) {
                $i++;
            } elseif (substr_compare($line, $delimiter, $i, strlen($delimiter)) === 0) {
                $i += strlen($delimiter);
                $sql .= substr($line, $from, $i - $from);
                yield ['sql' => $sql, 'delimiter' => $delimiter, 'head' => $head, 'rows' => $rows];
                [$sql, $head, $values, $depth, $rows, $executable] = ['', [], false, 0, 0, 0];
                [$from, $base] = [$i, 0];
            } elseif ($c === '#' || ($c === '-' && ($line[$i + 1] ?? '') === '-' && ctype_space($line[$i + 2] ?? "\n"))) {
                break;
            } elseif ($c === '/' && ($line[$i + 1] ?? '') === '*') {
                if (preg_match('/\G\/\*M?!\d*/', $line, $m, 0, $i)) {
                    $executable++;
                    $i += strlen($m[0]);
                } else {
                    $quote = '/*';
                    $i += 2;
                }
            } elseif ($executable > 0 && $c === '*' && ($line[$i + 1] ?? '') === '/') {
                $executable--;
                $i += 2;
            } elseif ($c === "'" || $c === '"' || $c === '`') {
                [$quote, $quoteStart] = [$c, $at];
                $i++;
            } elseif (($n = strspn($line, $word, $i)) > 0) {
                $text = substr($line, $i, $n);
                $cut = strpos($text, $delimiter);          // "END$$"
                if ($cut !== false && $cut > 0) {
                    [$text, $n] = [substr($text, 0, $cut), $cut];
                }
                $add('w', $text, $at);
                $values = $values || ($insert && strcasecmp($text, 'VALUES') === 0);
                $i += $n;
            } else {
                if ($values && $c === '(') {
                    $rows += $depth++ === 0 ? 1 : 0;
                } elseif ($values && $c === ')') {
                    $depth--;
                }
                $add('p', $c, $at);
                $i++;
            }
        }
        $sql .= substr($line, $from);
    }
    if ($quote !== '') {
        throw new RuntimeException('the SQL dump ends inside a string or comment (truncated or damaged file)');
    }
    if ($sql !== '') {
        yield ['sql' => $sql, 'delimiter' => '', 'head' => $head, 'rows' => $rows];
    }
}

/** The upper-cased word at $i of a token list, '' when it is not a word. */
function rivetSqlWord(array $head, int $i): string
{
    return ($head[$i][0] ?? '') === 'w' ? strtoupper($head[$i][1]) : '';
}

/**
 * The statement's bytes with a named DEFINER replaced by CURRENT_USER. Only the header of CREATE VIEW / TRIGGER / PROCEDURE / FUNCTION / EVENT
 * is looked at; every other statement is returned untouched.
 */
function rivetSqlRewriteDefiner(array $piece): string
{
    $head = $piece['head'];
    if (rivetSqlWord($head, 0) !== 'CREATE') {
        return $piece['sql'];
    }
    $definer = null;
    for ($i = 1, $n = count($head); $i < $n; $i++) {
        $word = rivetSqlWord($head, $i);
        if (in_array($word, RIVET_SQL_OBJECT_TYPES, true)) {
            return $word === 'TABLE' || $definer === null ? $piece['sql'] : substr_replace($piece['sql'], 'CURRENT_USER', $definer[0], $definer[1] - $definer[0]);
        }
        if ($word === 'DEFINER' && ($head[$i + 1][1] ?? '') === '=' && isset($head[$i + 2])) {
            $first = $i + 2;
            $last = ($head[$first + 1][1] ?? '') === '@' && isset($head[$first + 2]) ? $first + 2 : $first;
            if (rivetSqlWord($head, $first) !== 'CURRENT_USER') {
                $definer = [$head[$first][2], $head[$last][3]];
            }
            $i = $last;
        }
    }

    return $piece['sql'];
}

/** Writes $in to $out with DEFINER=`user`@`host` in CREATE headers replaced by CURRENT_USER. */
function rivetSqlRewriteDefinerFile(string $in, string $out): void
{
    $fh = fopen($in, 'rb');
    $to = fopen($out, 'wb');
    if (!$fh || !$to) {
        throw new RuntimeException('the SQL dump cannot be read or copied');
    }
    chmod($out, 0600);
    try {
        foreach (rivetSqlStatements($fh) as $piece) {
            $sql = rivetSqlRewriteDefiner($piece);
            if (fwrite($to, $sql) !== strlen($sql)) {
                throw new RuntimeException('the copy of the SQL dump could not be written (disk full?)');
            }
        }
    } finally {
        fclose($fh);
        fclose($to);
    }
}
