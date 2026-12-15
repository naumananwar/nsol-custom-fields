<?php
/**
 * Compatibility scan: every WordPress core function the plugin calls must exist in WP 6.5 (its @since is not newer).
 * Run inside WordPress:  wp eval-file tests/compat/wp-since.php   (exits 1 on a finding)
 */
$root = WP_PLUGIN_DIR . '/nsol-custom-fields';
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/src'));
$called=[]; $hooks=[];
foreach ($it as $f) { if ($f->getExtension()!=='php') continue;
  $tokens = token_get_all(file_get_contents($f)); $n=count($tokens);
  for($i=0;$i<$n;$i++){ if(is_array($tokens[$i]) && $tokens[$i][0]===T_STRING){
    $j=$i+1; while($j<$n && is_array($tokens[$j]) && $tokens[$j][0]===T_WHITESPACE)$j++;
    $p=$i-1; while($p>=0 && is_array($tokens[$p]) && $tokens[$p][0]===T_WHITESPACE)$p--;
    $prev = $p>=0 ? (is_array($tokens[$p])?$tokens[$p][0]:$tokens[$p]) : null;
    if(($tokens[$j]??null)==='(' && !in_array($prev,[T_OBJECT_OPERATOR,T_DOUBLE_COLON,T_FUNCTION,T_NEW,T_NULLSAFE_OBJECT_OPERATOR],true)) $called[$tokens[$i][1]]=basename($f);
  }}
}
$bad=[];$core=0;
foreach($called as $fn=>$file){ if(!function_exists($fn)) continue; $r=new ReflectionFunction($fn); if($r->isInternal()) continue;
  $path=$r->getFileName(); if(strpos($path,'/wp-includes/')===false && strpos($path,'/wp-admin/')===false) continue; $core++;
  $doc=$r->getDocComment(); if($doc && preg_match('/@since\s+([0-9.]+)/',$doc,$m) && version_compare($m[1],'6.5','>')) $bad[$fn]=$m[1]." ($file)";
}
echo "core functions checked: $core\n"; echo $bad ? print_r($bad,true) : "none newer than 6.5\n";
if ($bad) { exit(1); }
