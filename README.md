# EnhanceMarkup

MediaWiki 문법과 계산·문자열·날짜 태그를 확장합니다. **별도 Composer 패키지, JavaScript, jQuery, CDN이 필요하지 않습니다.** MediaWiki 자체에서 사용하는 라이브러리나 JS까지 제거하는 확장은 아닙니다.

## 설치와 업데이트

- MediaWiki 1.43 이상, PHP 8.1 이상 및 `mbstring`이 필요합니다.
- 확장 폴더를 `extensions/EnhanceMarkup`에 두고 `LocalSettings.php`에 다음을 추가합니다.

```php
wfLoadExtension('EnhanceMarkup');
```

`composer install`은 필요하지 않습니다. 업데이트 후 사용 중인 위키의 페이지 캐시를 무효화해야 기존 파서 출력이 새 HTML로 바뀝니다. 개별 페이지는 `action=purge`로 갱신할 수 있습니다. 이 확장에는 DB 스키마 변경이 없습니다.

## 태그 사용법

기존 태그 이름과 주요 속성을 유지합니다. 내용에 위키 문법을 허용하는 태그는 MediaWiki 파서로 처리하고, 문자열 변환 결과는 HTML이 아닌 텍스트로 출력합니다.

| 기능 | 예시 |
| --- | --- |
| 무작위 분기 | `<random range="2">첫 번째 내용|두 번째 내용</random>` |
| 이미지 링크 | `<imagelink>대상 문서 [[파일:Example.png\|200px]]</imagelink>` |
| 수학 상수와 반올림 자릿수 | `<pi>5</pi>`, `<log2>5</log2>`, `<euler>5</euler>`, `<sqrt2>5</sqrt2>` |
| 수식 | `<mathcalc>sqrt(9) + 2^3</mathcalc>` |
| 평균·중앙값·최빈값 | `<average>1,2,3</average>`, `<median>1,2,3</median>`, `<mode>a,b,a</mode>` |
| 추첨 | `<draw range="1-45" count="6" duplication="false" />` |
| 날짜 더하기 | `<datecalc>2024-01-01 + 1 year 5 months 2 days</datecalc>` |
| 나이 | `<age>2000-01-01</age>`, `<age>2000-00-00</age>` |
| 현재 날짜·시간 | `<date />`, `<datetime />`, `<svrtime>Asia/Seoul</svrtime>` |
| 디데이·윤년·요일 | `<dday>2030-01-01</dday>`, `<leapyear>2024</leapyear>`, `<dayofweek>2024-01-01</dayofweek>` |
| 배치·세로쓰기 | `<float val="right">내용</float>`, `<vertical>내용</vertical>` |
| 접기 | `<folding>제목\|\|내용</folding>` |
| 이동 문구 | `<mvphrase direction="left" speed="100">내용</mvphrase>` |
| 흐림 | `<blur>내용</blur>`, 분류 이름 끝의 `@@blur` |
| 색상표 | `<colorpalette type="rgb">255,0,0</colorpalette>`, `<colorpalette type="hex">ff0000</colorpalette>` |
| 글자색 | `<wordcolor color="red" bg="#fff">내용</wordcolor>` (`wordclr`도 지원) |
| 배지 | `<mdbadge type="build" value="passing" color="#4c1" />` |
| 진행률 | `<progress_bar percent="75" value="75%" width="100%" height="20px" />` |
| URL 변환 | `<urlencode>a+b</urlencode>`, `<urldecode>a%2Bb</urldecode>` |
| 해시 | `<hash type="sha256">내용</hash>` |
| 임의 문자열 | `<rdstr len="16" sets="up,low,num" />` |
| ASCII·바이트 변환 | `<ascii type="10" to="16">0 65 255</ascii>` (`str`, `10`, `16` 사이 변환) |
| 유니코드 | `<unicode type="16" to="str">U+AC00 U+1F600</unicode>` (`str` ↔ `16`) |
| 길이·개수 | `<len>가나다</len>`, `<count value="0">1000</count>` |
| 대소문자 | `<upper>abc</upper>`, `<lower>ABC</lower>`, `<isupper>ABC</isupper>`, `<islower>abc</islower>` |
| 올림·반올림·내림 | `<ceil digits="2">1.234</ceil>`, `<round digits="2">1.234</round>`, `<floor digits="2">1.234</floor>` |
| 뒤집기·공백 제거·정렬 | `<reverse>가나다</reverse>`, `<rmspaces>가 나</rmspaces>`, `<sort-asc>cba</sort-asc>`, `<sort-desc>abc</sort-desc>` |

표 안의 `\|`는 Markdown 표를 위한 이스케이프입니다. 실제 위키 문서에는 `|`를 입력합니다.

## 간단 문법

`[br]`, `[hr]`, `~~취소선~~`, `,,아래첨자,,`, `^^위첨자^^`, `{{{+1 큰 글자}}}`부터 `{{{+5 큰 글자}}}`, `{{{-1 작은 글자}}}`부터 `{{{-5 작은 글자}}}`를 지원합니다.

구분선은 **한 줄 전체**가 같은 기호 `-`, `*`, `_` 네 개 이상일 때 변환합니다. URL과 HTML 속성, 주석, `nowiki`, `pre`, `code`, `source`, `syntaxhighlight`, `math`, 이 확장의 태그 본문은 전역 치환에서 보호합니다. 위키 문법을 허용하는 태그 본문은 해당 태그의 재귀 파싱 과정에서 변환합니다. `~~~`, `~~~~` 서명 문법은 건드리지 않습니다.

각주는 `[* 내용]`, `[*A 내용]`, `[*A]`, `[**A]`를 지원하며 **Cite 확장**이 설치되어 있어야 실제 각주로 표시됩니다. 중첩 링크 등 복잡한 각주에는 Cite의 `<ref>` 문법을 사용하세요.

## 수식 계산

직접 구현한 제한된 파서로 계산하며 `eval`, PHP 코드 실행, 임의 함수 호출은 지원하지 않습니다.

- 연산: `+ - * / % ^ **`, 단항 `+ - !`, 괄호, 비교 `== != < <= > >=`, 논리 `&& ||`.
- 상수: `pi`, `e`, `true`, `false`. `pi()`도 지원합니다.
- 함수: `abs`, `acos`, `acosh`, `asin`, `asinh`, `atan`, `atan2`, `atanh`, `ceil`, `cos`, `cosh`, `deg2rad`, `exp`, `expm1`, `floor`, `fmod`, `hypot`, `log`, `ln`, `lg`, `log10`, `log1p`, `pow`, `rad2deg`, `round`, `sin`, `sinh`, `sqrt`, `tan`, `tanh`, `intdiv`.
- 집계: `min`, `max`, `avg`, `median`, `array`의 숫자 목록. 예: `avg(array(1,2,3))`.
- 추가 삼각함수: `sec`, `csc`, `cosec`, `cot`, `arcsec`, `arccsc`, `arccosec`, `arccot`, 기존 `arcsin`, `arccos`, `arctan`, `arctg`, `atn`, `tg`, `tn`, `ctg`, `cotan`, `cotg`, `ctn`, `arcctg`, `arccotan` 별칭.
- 진법 변환: `bindec`, `hexdec`, `octdec`, `decbin`, `dechex`, `decoct`. 16진 문자열은 `hexdec("ff")`처럼 따옴표로 감쌉니다.
- 조건식: `if(조건, 참일 때 식, 거짓일 때 식)`. 기존 `if("2>1", "10/2", "1/0")` 형식도 지원합니다. 선택되지 않은 분기는 계산하지 않습니다.
- 우선순위는 수학 관례를 따릅니다. `-2^2 = -4`, `2^3^2 = 512`, `2^-2 = 0.25`. 기존 라이브러리가 연속 거듭제곱을 `64`로 계산하던 오류를 수정했습니다.
- 참·거짓 계산 결과는 `1`, `0`입니다. `%`는 소수에도 사용할 수 있는 나머지 연산입니다.

## 안전 제한과 호환성

- 태그당 입력과 속성 값 합계는 64 KiB, 속성은 64개, 태그 중첩은 32단계까지입니다.
- 수식은 4096바이트, 1024토큰, 구문·계산 트리 깊이 64, 함수당 인수 256개까지입니다. 문자열로 지정하는 조건식의 중첩은 16단계입니다.
- 추첨 범위 끝값은 ±1,000,000,000, 추첨 개수와 임의 문자열 길이는 최대 1024입니다. 중복 없는 추첨은 전체 범위를 배열로 만들지 않습니다. 음수 범위 `-10--1`, 역순 범위, 단일 숫자도 지원합니다.
- 숫자 목록은 최대 4096개입니다. 비숫자 값, 무한대, 정의역 밖의 계산은 오류로 표시합니다. `0`은 정상 값입니다.
- 반올림 자릿수는 -14~14, 수학 상수 표시 자릿수는 0~14입니다. `<log2>`는 기존과 같이 **ln(2)**를 출력합니다.
- 색상은 HEX·색상명·쉼표로 구분한 RGB(A)/HSL(A)를 받습니다. 임의 CSS 선언, URL, 변수는 허용하지 않습니다. 크기는 0~10000의 `px`, `em`, `rem`, `%`, `vw`, `vh` 또는 단위 없는 `0`입니다.
- 날짜는 존재하는 날짜인지 검증합니다. `datecalc` 간격은 부호 있는 정수와 year/month/week/day/hour/minute/second 단위의 조합입니다. 상대 날짜는 유지하되 캐시를 끕니다.
- 시간대는 `$wgCriteriaTimezone`(시간 단위, 소수 허용), `$wgLocaltimezone`, MediaWiki 설정 순으로 결정합니다. `svrtime`은 빈 값/`PHP`로 PHP 기본 시간대, `WIKI`로 위키 시간대를 선택합니다.
- 날짜·나이·디데이는 다음 현지 자정까지, 시각은 1초까지 캐시합니다. 난수 태그는 캐시하지 않습니다. 시각은 페이지를 파싱할 때의 값이며 화면에서 계속 갱신되는 시계는 아닙니다.
- 접기는 `<details>/<summary>`로 동작합니다. 이동 문구는 서식을 보존하는 CSS 애니메이션이며 이전 `<marquee>`의 픽셀 속도와 완전히 같지는 않습니다. 방향은 left/right/up/down, 속도는 1~1000의 상대값이며 큰 값이 빠릅니다. 호버·내부 링크 포커스 시 일시 정지하고, 시스템의 동작 줄이기 설정을 따릅니다.
- 같은 이름의 태그를 중첩할 때는 MediaWiki의 `#tag` 형식을 사용합니다. 예: `<folding>바깥||{{#tag:folding|안쪽{{!}}{{!}}본문}}</folding>`.
- 분류 `@@blur`는 화면의 접미사만 숨기며 **실제 분류 소속과 링크 목적지는 유지**합니다. 흐림은 시각 효과이며 접근 제어가 아닙니다.
- 유니코드 변환은 `mbstring`으로 동작합니다. `intl`이 있으면 이전과 같이 NFC 정규화를 추가합니다. 문자열 길이·뒤집기·정렬은 UTF-8 코드 포인트 단위입니다. 확장 바이트 128~255는 유효한 UTF-8의 대응 문자로 출력합니다.

## 코드와 검사

| 파일 | 역할 |
| --- | --- |
| `includes/EnhanceMarkupHooks.php` | 태그 등록·안전한 출력 경계·렌더링·캐시·분류 훅 |
| `includes/EnhanceMarkupValue.php` | 숫자·정수·색상·크기 검증 |
| `includes/EnhanceMarkupMath.php` | 허용 목록에 기반한 수식 파서 |
| `includes/EnhanceMarkupMarkup.php` | 보호 영역을 보존하는 간단 문법 변환 |
| `resources/ext.EnhanceMarkup.styles.css` | 모든 스타일과 애니메이션 |

```sh
php tests/run.php
```

테스트는 외부 테스트 라이브러리 없이 실행합니다. 프레임워크 대역 객체로 태그 등록, 출력 이스케이프, 계산, 입력 제한, 추첨, 캐시, 문법 치환을 검증합니다. 실제 MediaWiki 파서·스킨과의 통합 검사는 별도의 설치 환경에서 수행해야 합니다.

실제 MediaWiki 파서 통합 회귀 검사는 이 확장을 로드한 **테스트용 위키**의 루트에서 실행합니다. 분류 링크 검사로 테스트용 분류 정보를 생성할 수 있으므로 운영 환경에서는 실행하지 마세요.

```sh
php maintenance/run.php extensions/EnhanceMarkup/tests/MediaWikiIntegration.php
```

표준 확장 경로가 아니면 `MW_INSTALL_PATH` 환경 변수에 MediaWiki 루트를 지정합니다.
