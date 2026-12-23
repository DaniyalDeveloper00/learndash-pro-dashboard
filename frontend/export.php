<?php
/**
 * Frontend - Excel (.xlsx) export, next to the existing CSV export.
 *
 * The .xlsx file is built here without any extra library or PHP extension (a minimal ZIP "store" writer),
 * so it works on every host. The existing CSV code is untouched: it still builds $rows, and only the last step
 * (lddash_export_payload) decides whether the browser receives CSV text or an Excel file.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

/**
 * Renders the "Export CSV" + "Export Excel" button pair. $attrs = the data-* attributes of the original CSV button.
 */
function lddash_export_btns($attrs,$cls='alt',$csv_label='',$xl_label=''){
    $csv_label=$csv_label!==''?$csv_label:__('Export CSV', 'ld-pro-dashboard'); $xl_label=$xl_label!==''?$xl_label:__('Export Excel', 'ld-pro-dashboard');
    return '<span class="ld-xb">'.lddash_btn($csv_label,$attrs,$cls,'download').lddash_btn($xl_label,$attrs.' data-fmt="xlsx"',$cls,'download').'</span>';
}

/**
 * Builds the AJAX answer for an export. Default = CSV (exactly as before). When the button sent data-fmt="xlsx" the rows
 * are returned as a base64 encoded Excel file instead.
 */
function lddash_export_payload($rows,$csv_name){
    if(sanitize_key($_POST['fmt']??'')==='xlsx'){
        return ['xlsx'=>base64_encode(lddash_xlsx_out($rows)),'name'=>preg_replace('/\.csv$/i','',$csv_name).'.xlsx'];
    }
    return ['csv'=>lddash_csv_out($rows),'name'=>$csv_name];
}

/**
 * Excel column letters for a 0-based index (0 = A, 25 = Z, 26 = AA).
 */
function lddash_xl_col($i){ $s=''; $i=(int)$i; do{ $s=chr(65+$i%26).$s; $i=intdiv($i,26)-1; }while($i>=0); return $s; }

/**
 * Makes a value safe for XML (valid UTF-8, no control characters).
 */
function lddash_xl_text($v){
    $v=(string)$v; if(function_exists('wp_check_invalid_utf8')) $v=wp_check_invalid_utf8($v);
    $v=preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',$v);
    return htmlspecialchars((string)$v,ENT_XML1|ENT_QUOTES,'UTF-8');
}

/**
 * Minimal ZIP writer (no compression). $files = [ 'path/in/zip' => 'content' ]. Returns the binary zip string.
 */
function lddash_zip_store($files){
    $out=''; $cd=''; $n=0; $t=getdate(); $dt=(($t['hours']<<11)|($t['minutes']<<5)|(int)($t['seconds']/2)); $dd=((max(1980,$t['year'])-1980)<<9)|($t['mon']<<5)|$t['mday'];
    foreach($files as $name=>$data){
        $crc=crc32($data)&0xFFFFFFFF; $len=strlen($data); $nl=strlen($name); $off=strlen($out);
        $out.=pack('VvvvvvVVVvv',0x04034b50,20,0,0,$dt,$dd,$crc,$len,$len,$nl,0).$name.$data;
        $cd.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,0,$dt,$dd,$crc,$len,$len,$nl,0,0,0,0,0,$off).$name;
        $n++;
    }
    return $out.$cd.pack('VvvvvVVv',0x06054b50,0,0,$n,$n,strlen($cd),strlen($out),0);
}

/**
 * Converts an array of rows (first row = header) into the binary content of an .xlsx file.
 */
function lddash_xlsx_out($rows){
    $ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main'; $xml='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
    $rows=array_values((array)$rows); $sd=''; $w=[];
    foreach($rows as $ri=>$r){
        $r=array_values((array)$r); $cells='';
        foreach($r as $ci=>$v){
            if($v===null||$v==='') continue;
            $ref=lddash_xl_col($ci).($ri+1); $st=$ri===0?' s="1"':'';
            $len=function_exists('mb_strlen')?mb_strlen((string)$v):strlen((string)$v); if(!isset($w[$ci])||$len>$w[$ci]) $w[$ci]=$len;
            if((is_int($v)||is_float($v))&&is_finite((float)$v)) $cells.='<c r="'.$ref.'"'.$st.'><v>'.$v.'</v></c>';
            elseif(is_string($v)&&$ri>0&&preg_match('/^-?(0|[1-9][0-9]{0,14})(\.[0-9]{1,6})?$/',$v)) $cells.='<c r="'.$ref.'"><v>'.$v.'</v></c>';
            else $cells.='<c r="'.$ref.'"'.$st.' t="inlineStr"><is><t xml:space="preserve">'.lddash_xl_text($v).'</t></is></c>';
        }
        $sd.='<row r="'.($ri+1).'">'.$cells.'</row>';
    }
    $cols=''; foreach($w as $ci=>$len){ $cols.='<col min="'.($ci+1).'" max="'.($ci+1).'" width="'.min(60,max(10,$len+3)).'" customWidth="1"/>'; }
    $sheet=$xml.'<worksheet xmlns="'.$ns.'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>'.($cols?'<cols>'.$cols.'</cols>':'').'<sheetData>'.$sd.'</sheetData></worksheet>';
    $styles=$xml.'<styleSheet xmlns="'.$ns.'"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    return lddash_zip_store([
        '[Content_Types].xml'=>$xml.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels'=>$xml.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml'=>$xml.'<workbook xmlns="'.$ns.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels'=>$xml.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml'=>$styles,
        'xl/worksheets/sheet1.xml'=>$sheet,
    ]);
}
