<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Business rules that no test names yet
|--------------------------------------------------------------------------
|
| Each rule of section 5 of docs/especificacion.md waits here until a test
| names it at the start of its description, as in it('R14: ...'). Each
| value says the delivery cut in which the rule is first due and the
| issues of that cut that cite it. The issue that names a rule in a test
| removes it from this list, and BusinessRulesTest fails while a named
| rule stays. The list is reviewed before every delivery tag (#16); in
| v-final every rule that stays here says why.
|
*/

return [];
