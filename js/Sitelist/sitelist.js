function openInNewTab(url) {
  var win = window.open(url, '_blank');
}

function sleep(ms) {
  return new Promise(resolve => setTimeout(resolve, ms));
}

async function openAllLinks(timeout = 500) {
    var links = document.getElementsByTagName('a');
    console.log(links);
    var last = links[links.length - 1];
    for (var a of links) {
	var s = a.previousSibling;
	if (! (s.nodeName == "INPUT" && s.type == "checkbox" && ! s.checked))  {
	    console.log(a.href);
	    openInNewTab(a.href);
	    if ( a != last) {
		//console.log('Sleep');
		await sleep(timeout);
	    }
	}
    }
}

function insertSelector() {
var links = document.getElementsByTagName('a');
    for (var a of links) {
	var s = document.createElement("input");
	s.type="checkbox";
	if (a.dataset['checked']) {
	    s.checked = true;
	}
	a.parentNode.insertBefore(s, a);
    }
}
