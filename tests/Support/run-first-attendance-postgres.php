<?php
// Reuse the verified 5.02 cluster/port/nonce/role guards; select the integrated suite.
putenv('DA01_TEST_INCREMENT=502');
putenv('ACERCA_FLOW506_TEST=1');
require __DIR__.'/run-da01a-postgres.php';
