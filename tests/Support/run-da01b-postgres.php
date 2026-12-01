<?php

// Reuse the verified runner; B always gets its own new cluster, port and transcript.
putenv('DA01_TEST_INCREMENT=b');
require __DIR__.'/run-da01a-postgres.php';
