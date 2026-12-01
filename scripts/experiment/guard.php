<?php
// Own standalone clone only. Never a worktree or an existing evaluation.
function experimentRoot(string $root):void {
 if(!is_dir($root.'/.git')||is_link($root.'/.git'))throw new RuntimeException('Standalone clone required');
 $head=trim(file_get_contents($root.'/.git/HEAD'));
 if(!preg_match('~^ref: refs/heads/(checkpoint/experimento-ia-20261130|experimento/[a-zA-Z0-9/_-]+)$~D',$head))throw new RuntimeException('Experiment branch required');
 foreach(['.env','.env.acceptance-not-used','public/hot'] as $f)if(file_exists($root.'/'.$f))throw new RuntimeException('Unexpected environment or development server file: '.$f);
 foreach(['ACERCA_TRIAL_REGRESSION_SCHEMA','ACERCA_SEO_TEST_SCHEMA','ACERCA_PG18_LINUX_MANIFEST','DA01A_PG_MANIFEST','DA01B_PG_MANIFEST','LABOR502_PG_MANIFEST','ACERCA_BILLING_LAB','DEMO_PG_TEST_DIR'] as $v)if(getenv($v))throw new RuntimeException('External laboratory override rejected');
 if(is_link($root.'/.experiment'))throw new RuntimeException('Private directory cannot be a link');
}
