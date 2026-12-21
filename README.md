# EnhanceMarkup

EnhanceMarkup adds short wiki syntax and tags for calculations, dates, text and layout.
It needs MediaWiki 1.43 or later, PHP 8.1 or later and mbstring.
It adds no JavaScript, jQuery, CDN or third-party Composer dependency.

## Install and update

Place the folder in `extensions/EnhanceMarkup` and add this line to `LocalSettings.php`.

```php
wfLoadExtension('EnhanceMarkup');
```

No Composer install or database update is needed. Purge cached pages after an update.
Use `action=purge` to refresh one page.

## Base-2 logarithms

**Upgrade note** — Older versions treated the body of `<log2>` as the number of
decimal places for ln(2). Replace old uses such as `<log2>3</log2>` with
`<mathcalc>round(ln(2),3)</mathcalc>` to keep the result 0.693.
For an empty old tag, use `<mathcalc>ln(2)</mathcalc>`.

The tag now reads a positive number. Both `<log2>8</log2>` and
`<mathcalc>log2(8)</mathcalc>` return 3. Use `<log2 digits="3">3</log2>`
to get 1.585. The optional digits value ranges from 0 to 14.
Zero, negative numbers and missing input produce an error.

## Tag examples

Use a plain `|` in wiki text wherever this table escapes a pipe.
Rich text tags use the wiki parser. Text conversions escape HTML.

| Feature | Example |
| --- | --- |
| Random choice | `<random range="2">First\|Second</random>` |
| Image link | `<imagelink>Page [[File:Example.png\|200px]]</imagelink>` |
| Constants and decimal places | `<pi>5</pi>`, `<euler>5</euler>`, `<sqrt2>5</sqrt2>` |
| Expression | `<mathcalc>sqrt(9) + 2^3</mathcalc>` |
| Mean, median and mode | `<average>1,2,3</average>`, `<median>1,2,3</median>`, `<mode>a,b,a</mode>` |
| Draw numbers | `<draw range="1-45" count="6" duplication="false" />` |
| Add a time interval | `<datecalc>2024-01-01 + 1 year 5 months 2 days</datecalc>` |
| Age | `<age>2000-01-01</age>`, `<age>2000-00-00</age>` |
| Date and time | `<date />`, `<datetime />`, `<svrtime>Asia/Seoul</svrtime>` |
| Days until a date, leap year and weekday | `<dday>2030-01-01</dday>`, `<leapyear>2024</leapyear>`, `<dayofweek>2024-01-01</dayofweek>` |
| Layout | `<float val="right">Text</float>`, `<vertical>Text</vertical>` |
| Collapsible section | `<folding>Title\|\|Text</folding>` |
| Moving text | `<mvphrase direction="left" speed="100">Text</mvphrase>` |
| Blur | `<blur>Text</blur>`, or end a category name with `@@blur` |
| Color sample | `<colorpalette type="rgb">255,0,0</colorpalette>`, `<colorpalette type="hex">ff0000</colorpalette>` |
| Text color | `<wordcolor color="red" bg="#fff">Text</wordcolor>` (`wordclr` also works) |
| Badge | `<mdbadge type="build" value="passing" color="#4c1" />` |
| Progress bar | `<progress_bar percent="75" value="75%" width="100%" height="20px" />` |
| URL encoding | `<urlencode>a+b</urlencode>`, `<urldecode>a%2Bb</urldecode>` |
| Hash | `<hash type="sha256">Text</hash>` |
| Random string | `<rdstr len="16" sets="up,low,num" />` |
| ASCII and bytes | `<ascii type="10" to="16">0 65 255</ascii>` (`str`, `10`, `16` in either direction) |
| Unicode | `<unicode type="16" to="str">U+AC00 U+1F600</unicode>` (`str` ↔ `16`) |
| Length and occurrences | `<len>가나다</len>`, `<count value="0">1000</count>` |
| Letter case | `<upper>abc</upper>`, `<lower>ABC</lower>`, `<isupper>ABC</isupper>`, `<islower>abc</islower>` |
| Rounding | `<ceil digits="2">1.234</ceil>`, `<round digits="2">1.234</round>`, `<floor digits="2">1.234</floor>` |
| Reverse, remove spaces and sort | `<reverse>가나다</reverse>`, `<rmspaces>가 나</rmspaces>`, `<sort-asc>cba</sort-asc>`, `<sort-desc>abc</sort-desc>` |

## Short syntax

Use `[br]`, `[hr]`, `~~strike~~`, `,,subscript,,` and `^^superscript^^`.
Change the font size with `{{{+1 bigger}}}` or `{{{-1 smaller}}}` using levels 1 through 5.
Four or more identical `-`, `*` or `_` characters on their own line create a rule.

The converter skips the replacement pass when no short syntax marker is present.
It protects URLs, HTML attributes, comments, signatures, extension tag bodies
and the contents of `nowiki`, `pre`, `code`, `source`, `syntaxhighlight` and `math`.
Rich text tags parse their own content separately.

Install Cite to display `[* note]`, `[*A note]`, `[*A]` and `[**A]`.
Use Cite's `<ref>` for complex notes with nested links.

## Expressions

The parser accepts only the operations below. It never executes PHP code.

- Operators include `+ - * / % ^ **`, unary `+ - !`, comparisons `== != < <= > >=` and logic `&& ||`.
  Powers group from the right. Examples include `-2^2 = -4`, `2^3^2 = 512` and `2^-2 = 0.25`.
  Remainders accept decimals. True and false return 1 and 0.
- Constants include `pi`, `pi()`, `e`, `true` and `false`.
- Use `if(condition, yes, no)` or `if("2>1", "10/2", "1/0")`. Only the selected branch runs.
- Use `min`, `max`, `avg` and `median` with numbers or an array such as `avg(array(1,2,3))`.
- Math functions include `abs acos acosh asin asinh atan atan2 atanh ceil cos cosh deg2rad exp expm1 floor fmod hypot log ln lg log2 log10 log1p pow rad2deg round sin sinh sqrt tan tanh intdiv`.
- Other trigonometric functions and aliases include `sec csc cosec cot arcsec arccsc arccosec arccot arcsin arccos arctan arctg atn tg tn ctg cotan cotg ctn arcctg arccotan`.
- Convert bases with `bindec hexdec octdec decbin dechex decoct`. Quote hexadecimal text as in `hexdec("ff")`.

## Limits and behavior

- Each tag accepts up to 64 KiB of input and attribute values, 64 attributes and 32 nesting levels.
- Expressions allow 4096 bytes, 1024 tokens, 64 levels of parsing and evaluation,
  256 arguments per function and 16 nested quoted expressions.
- Draw endpoints range from -1,000,000,000 to 1,000,000,000. Single values, reversed
  ranges and negative ranges such as `-10--1` work. Unique draws store only the swaps needed.
  Draw counts and random strings have a limit of 1024.
- Both `<average>` and `avg()` keep small terms when large values cancel.
  For example, `avg(1e16,1,-1e16)` returns about 0.33333333333333.
  If the sum overflows, the calculation retries with smaller values.
- Lists accept up to 4096 items. Numeric operations reject nonnumeric values,
  nonfinite results and values outside their domain. Rounding accepts -14 to 14 places.
  Constants accept 0 to 14 places.
  Both `<floor digits="2">0.29</floor>` and `<ceil digits="2">0.29</ceil>`
  return 0.29. A negative precision rounds to tens, hundreds or larger units.
- Colors accept HEX, names and comma-separated RGB(A) or HSL(A) values.
  CSS declarations, URLs and variables are blocked. Lengths accept 0 to 10000
  in px, em, rem, %, vw or vh. Only zero can omit its unit.
- Dates must exist. Combine signed integers with years, months, weeks, days, hours,
  minutes or seconds in `datecalc`. Relative dates and random results disable caching.
- The time zone comes from `$wgCriteriaTimezone` (hours, including fractions),
  then `$wgLocaltimezone`, then the wiki configuration. For `svrtime`, use PHP or
  an empty body for the PHP default, WIKI for the wiki zone, or a time zone name.
- Date, age and countdown results expire at local midnight. Time results expire
  after one second. The displayed time stays fixed until the next parse.
- Folding uses native details and summary elements. Nest identical tags with
  `<folding>Outer||{{#tag:folding|Inner{{!}}{{!}}Text}}</folding>`.
- Moving text supports left, right, up and down. Higher speeds from 1 to 1000
  move faster. CSS motion pauses on hover or link focus and respects reduced motion.
  The speed differs from the old marquee pixel rate.
- A category ending in `@@blur` keeps its membership and link target. Only the
  displayed suffix disappears. Blur provides no access control.
- Unicode conversion uses mbstring and adds NFC normalization when intl is installed.
  Length, reverse and sort use UTF-8 code points. Bytes 128 to 255 map to the corresponding Unicode characters.

## Source and tests

| File under includes/ | Purpose |
| --- | --- |
| EnhanceMarkupDateTags.php | Calculate calendar dates and cache results in the selected time zone |
| EnhanceMarkupNumberTags.php | Handle constants, logarithms, statistics and rounding |
| EnhanceMarkupTextTags.php | Convert text, bytes and Unicode code points |
| EnhanceMarkupRandomTags.php | Choose a branch, draw numbers and generate random strings without caching |
| EnhanceMarkupDisplayTags.php | Render wiki content, images, colors and layout with the shared style module |
| EnhanceMarkupHooks.php | Register tags, check input, escape plain results and handle wiki hooks |
| EnhanceMarkupValue.php | Validate numbers, colors and lengths |
| EnhanceMarkupExpressionParser.php | Read tokens and build a tree using operator precedence |
| EnhanceMarkupMath.php | Evaluate the tree and call allowed functions |
| EnhanceMarkupMarkup.php | Convert short syntax outside protected text |

Styles and animations live in `resources/ext.EnhanceMarkup.styles.css`.
Run `php tests/run.php math` for calculations. See [unit test groups](tests/README.md)
for focused checks. The unit tests use local MediaWiki doubles.

Run the integration check from the root of a test wiki with the extension enabled.
It may create category data. Keep it off production wikis.

```sh
php maintenance/run.php extensions/EnhanceMarkup/tests/MediaWikiIntegration.php
```

Set `MW_INSTALL_PATH` to the wiki root for a nonstandard extension location.
