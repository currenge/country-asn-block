"""Count forms inside forms in an HTML page (QA 1.2.1, N-06).

Usage: python3 -I check-nested-forms.py page.html
Prints the number of <form> tags opened while another form was still open.
"""
import sys
from html.parser import HTMLParser


class FormDepth(HTMLParser):
    def __init__(self):
        super().__init__()
        self.depth = 0
        self.nested = 0

    def handle_starttag(self, tag, attrs):
        if tag == 'form':
            if self.depth > 0:
                self.nested += 1
            self.depth += 1

    def handle_endtag(self, tag):
        if tag == 'form' and self.depth > 0:
            self.depth -= 1


p = FormDepth()
with open(sys.argv[1], encoding='utf-8', errors='replace') as f:
    p.feed(f.read())
print(p.nested)
