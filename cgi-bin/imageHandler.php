<?php
include_once 'php-image-resize/lib/ImageResize.php';
use \Gumlet\ImageResize;

if (!defined('IMAGETYPE_WEBP')) {
  define('IMAGETYPE_WEBP', 18);
}

class PNG_Reader
{
    private $_chunks;
    private $_fp;

    function __construct($file) {
        if (!file_exists($file)) {
            throw new Exception('File does not exist');
        }

        $this->_chunks = array ();

        // Open the file
        $this->_fp = fopen($file, 'r');

        if (!$this->_fp)
            throw new Exception('Unable to open file');

        // Read the magic bytes and verify
        $header = fread($this->_fp, 8);

        if ($header != "\x89PNG\x0d\x0a\x1a\x0a")
            throw new Exception('Is not a valid PNG image');

        // Loop through the chunks. Byte 0-3 is length, Byte 4-7 is type
        $chunkHeader = fread($this->_fp, 8);

        while ($chunkHeader) {
            // Extract length and type from binary data
            $chunk = @unpack('Nsize/a4type', $chunkHeader);

	    //print_r($chunk);
            // Store position into internal array
            if (!array_key_exists($chunk['type'], $this->_chunks) ||
		$this->_chunks[$chunk['type']] === null)
	      $this->_chunks[$chunk['type']] = array ();
            $this->_chunks[$chunk['type']][] = array (
                'offset' => ftell($this->_fp),
                'size' => $chunk['size']
            );

            // Skip to next chunk (over body and CRC)
            fseek($this->_fp, $chunk['size'] + 4, SEEK_CUR);

            // Read next chunk header
            $chunkHeader = fread($this->_fp, 8);
        }
	//print_r($this->_chunks);
    }

    function __destruct() { fclose($this->_fp); }

    // Returns all chunks of said type
    public function get_chunks($type) {
      if (!array_key_exists($type, $this->_chunks) ||
	  $this->_chunks[$type] === null)
            return null;

        $chunks = array ();

        foreach ($this->_chunks[$type] as $chunk) {
            if ($chunk['size'] > 0) {
                fseek($this->_fp, $chunk['offset'], SEEK_SET);
                $chunks[] = fread($this->_fp, $chunk['size']);
            } else {
                $chunks[] = '';
            }
        }

        return $chunks;
    }

    public function getExif() {
      $rawTextData = $this->get_chunks('tEXt');

      if ($rawTextData == null) {
	return array();
      }
      
      $metadata = array();
      foreach ($rawTextData as $elem) {
	$line=explode("\0", $elem);
	$metadata[$line[0]]=$line[1];
      }
      return $metadata;
    }
}

error_reporting(E_ALL);
ini_set("display_errors", 1);

abstract class Keyword
{
    const Bool = 0;
    const String = 1;
    const Numeric = 2;
    const Integer = 3;
    const PositiveInteger = 4;

    public static function cannonicBool(&$inArr, $key, &$modified) {
      if (array_key_exists($key, $inArr)) {
	if (in_array($inArr[$key],array('true', 'false')))
	  return;
	$modified=true;
	$inArr[$key]=$inArr[$key]?'true':'false';
      }
    }

    public static function unprocessable($reason) {
      header("HTTP/1.1 422 Unprocessable Entity");
      header("Content-Type: text/plain; charset=utf-8");
      print $reason;
      exit(1);
    }
    
    public static function cannonic($inArr,
				    $allowedKeywords,
				    &$modified=false)
    {
      $loc=array_shift ($inArr);
      foreach ($inArr as $key => $value) {
	if (! in_array($key,array_keys($allowedKeywords))) {
	  print ('Unset ' . $key);
	  unset($inArr[$key]);
	  $modified=true;
	}
	elseif ($allowedKeywords[$key] == Keyword::Bool) {
	  Keyword::cannonicBool($inArr, $key, $modified);
	}
	elseif ($allowedKeywords[$key] == Keyword::PositiveInteger) {
	  if (!filter_var($value, FILTER_VALIDATE_INT) || ($value<=0)) {
	    Keyword::unprocessable("$key only takes positive integer values, '$value' is not a positive integer");
	  }
	}
      }
      if (!$modified) {
	$keys=array_keys($inArr);
	for ($i=1; $i < count($keys); $i++) {
	  if ($keys[$i-1] > $keys[$i]) {
	    $modified=1;
	    ksort($inArr);
	    break;
	  }
	}
      }
      else {
	ksort($inArr);
      }
      return array('' => $loc) + $inArr;
    }

    public static function redirect($opts) {
      $nLoc=$opts[''];
      $keys=array_keys($opts);
      if (count($opts) > 1) {
	$nLoc.='?'.$keys[1].'='.$opts[ $keys[1] ];
      }
      for ($i=2; $i<count($opts); $i++) {
	$nLoc.='&'.$keys[$i].'='.$opts[ $keys[$i] ];
      }
      header("HTTP/1.1 302 Found");
      if (!$nLoc)
	$nLoc='?';
      header("Location: $nLoc");
      exit(0);
    }

}

$allowedKeywords=array(
		       'greyscale' => Keyword::Bool,
		       'copyright' => Keyword::Bool,
		       'format' => Keyword::String,
		       'height' => Keyword::PositiveInteger,
		       'width' => Keyword::PositiveInteger,
		       'cropheight' => Keyword::PositiveInteger,
		       'cropwidth' => Keyword::PositiveInteger
		       );
  



function str_startswith($needle, $stack) {
  return substr($stack, 0, strlen($needle)) === $needle;
}

function str_endswith($haystack, $needle)
{
    $length = strlen($needle);

    return $length === 0 || 
    (substr($haystack, -$length) === $needle);
}

$modified=false;
$opts=Keyword::cannonic($_GET, $allowedKeywords, $modified);
if (!str_startswith('/var/www/sites/', $opts[''])) {
  header("HTTP/1.1 403 Forbidden");
  print ('FORBIDDEN');
  exit(0);
}
$baseloc=str_replace('/var/www/sites/','https://',$opts['']);
if (getBoolOpt('copyright', $opts)) {
  if (count($opts)>2) {
    Keyword::redirect(array('' => $baseLoc, 'copyright' => 'true'));
  }
}
elseif (array_key_exists('copyright', $opts)) {
  unset($opts['copyright']);
  $modified=true;
}

if ($modified) {
  $opts['']=$baseloc;
  Keyword::redirect($opts);
  exit(0);
}

$sFilename=$_GET['location'];

function toGMTime($time) {
  return gmdate('D, d M Y H:i:s', $time) . ' GMT';
}

$modTime=filemtime($sFilename);

if(array_key_exists('HTTP_IF_MODIFIED_SINCE', $_SERVER)) {
  $HTTP_IF_MODIFIED_SINCE = $_SERVER['HTTP_IF_MODIFIED_SINCE'];
  $if_modified_since = preg_replace('/;.*$/', '', $HTTP_IF_MODIFIED_SINCE);

  if (strtotime($if_modified_since) >= $modTime) {
    header("HTTP/1.0 304 Not Modified");
    exit(0);
  }
}
$modTime=toGMTime($modTime);
header("Last-Modified: $modTime");

$image= new ImageResize($sFilename);

function getBoolOpt($key, $opts) {
  return (array_key_exists($key, $opts) && strcmp($opts[$key],"true")==0);
}

function getNumOpt($key, $opts) {
  if (! array_key_exists($key, $opts))
    return NULL;

  return $opts[$key];
}

function getStringOpt($key, $opts) {
  if (! array_key_exists($key, $opts))
    return NULL;
  return $opts[$key];
}

if (getBoolOpt('copyright', $opts)) {
  if (count($opts)>2) {
    Keyword::redirect(array('' => $baseLoc, 'copyright' => 'true'));
  }
  header("Content-Type: text/plain; charset=utf-8");
  if (str_endswith($sFilename,'.png')) {
    $png = new PNG_Reader($sFilename);
    $exif = $png->getExif();
  }
  else {
    $exif=exif_read_data($sFilename);
  }
  if (isset($exif['Author'])) {
    print "Author: ". $exif['Author']."\n";
  }
  if (isset($exif['Copyright'])) {
    print "Copyright: ". $exif['Copyright']."\n";
  }
  if (isset($exif['ImageDescription'])) {
    print "ImageDescription: ". $exif['ImageDescription']."\n";
  }
  exit(0);
}

if (getBoolOpt('greyscale', $opts)) {
  $image->addFilter(function ($imageDesc) {
      //imagefilter($imageDesc, IMG_FILTER_GAUSSIAN_BLUR);
      imagefilter($imageDesc, IMG_FILTER_GRAYSCALE);
    });
}

$height=getNumOpt('height',$opts);
$width=getNumOpt('width',$opts);
if ($height) {
  if ($width) {
    $image->resizeToBestFit($width, $height);
  }
  else {
    $image->resizeToHeight($height);
  }
}
elseif ($width) {
  $image->resizeToWidth($width);
}

$cropheight=getNumOpt('cropheight',$opts);
$cropwidth=getNumOpt('cropwidth',$opts);

if ($cropheight) {
  if (!$cropwidth) {
    $cropwidth=$image->getDestWidth();
  }
  $image->freecrop($cropwidth, $cropheight, 0, 0);
}
elseif ($cropwidth) {
  $cropheight=$image->getDestHeight();
  $image->freecrop($cropwidth, $cropheight, 0, 0);
}


for ($i=0;$i<0;$i++) {
  $image->addFilter(function ($imageDesc) {
      imagefilter($imageDesc, IMG_FILTER_GAUSSIAN_BLUR);
    });
}

//$image= new Image($sFilename);
$format=getStringOpt('format',$opts);


if ($format) {
  switch($format) {
    case "webp":
      $format=IMAGETYPE_WEBP;
      break;
    case "png":
      $format=IMAGETYPE_PNG;
      break;
    case "jpg":
      $format=IMAGETYPE_JPEG;
      break;
  default:
    $format=null;
  }

}


$image->output($format);
//print_r ($_GET);
//print_r($opts);
?>
