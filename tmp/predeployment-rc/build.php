<?php
// Run from repository root. The path list freezes the reviewed inputs.
declare(strict_types=1);
date_default_timezone_set('UTC');
$dir=__DIR__;
$paths=file("$dir/source-paths.txt", FILE_IGNORE_NEW_LINES);
$paths[0]=preg_replace('/^\xEF\xBB\xBF/', '', $paths[0]);
sort($paths,SORT_STRING);
$out=$argv[1]??"$dir/iqams-source.zip";
$zip=new ZipArchive();
if($zip->open($out,ZipArchive::CREATE|ZipArchive::EXCL)!==true)throw new RuntimeException('Use a fresh output filename.');
$manifest=[];
foreach($paths as $p){
 if(!is_file($p)||is_link($p)||str_starts_with($p,'/')||str_contains($p,'..')||str_contains($p,'\\'))throw new RuntimeException("Invalid source path $p");
 $bytes=file_get_contents($p);
 if($bytes===false||!$zip->addFromString($p,$bytes)||!$zip->setCompressionName($p,ZipArchive::CM_STORE)||!$zip->setMtimeName($p,946684800)||!$zip->setExternalAttributesName($p,ZipArchive::OPSYS_UNIX,0100644<<16))throw new RuntimeException("Cannot archive $p");
 $manifest[]=hash('sha256',$bytes).'  '.$p;
}
if(!$zip->close())throw new RuntimeException('Archive failed');
$z=new ZipArchive();if($z->open($out)!==true||$z->numFiles!==count($paths))throw new RuntimeException('Archive count mismatch');
foreach($paths as $i=>$p){if(hash('sha256',$z->getFromName($p)).'  '.$p!==$manifest[$i])throw new RuntimeException("Verification failed $p");}
$z->close();
$contents=implode("\n",$manifest)."\n";
if(file_exists("$dir/source.sha256") && file_get_contents("$dir/source.sha256")!==$contents)throw new RuntimeException('Inputs differ from original manifest.');
file_put_contents("$dir/source.sha256",$contents);
echo count($paths)." files ".hash_file('sha256',$out).PHP_EOL;
