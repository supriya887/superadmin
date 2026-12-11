<?php

$path = 'C:/xampp/htdocs/superadmin/app/Http/Controllers/SuperAdmin/Crm/QuotationController.php';
$src = file_get_contents($path);

$src = str_replace(
    "    public function download(Quotation \$quotation)\r\n    {",
    "    public function download(Quotation \$quotation)\r\n    {\r\n        return \$this->quotationFile(\$quotation);\r\n    }\r\n\r\n    protected function quotationFile(Quotation \$quotation)\r\n    {",
    $src
);

$src = str_replace(
    <<<'OLD'
    public function invoice(Quotation $quotation)
    {
        if (!$this->quotationIsApproved($quotation)) {
            return redirect()
                ->route('crm.quotations.show', $quotation)
                ->with('error', 'Invoice is available after the quotation is approved.');
        }

        return view('superadmin.crm.quotations.invoice', $this->invoiceViewData($quotation));
    }
OLD
,
    <<<'NEW'
    public function invoice(Quotation $quotation)
    {
        $data = $this->invoiceState($quotation);
        if (!empty($data['error'])) {
            return redirect()
                ->route('crm.quotations.show', $quotation)
                ->with('error', $data['error']);
        }

        return view('superadmin.crm.quotations.invoice', $data);
    }

    protected function invoiceState(Quotation $quotation): array
    {
        if (!$this->quotationIsApproved($quotation)) {
            return ['error' => 'Invoice is available after the quotation is approved.'];
        }

        return $this->invoiceViewData($quotation);
    }
NEW
,
    $src
);

$src = str_replace(
    <<<'OLD'
    public function downloadInvoice(Quotation $quotation)
    {
        if (!$this->quotationIsApproved($quotation)) {
            return redirect()
                ->route('crm.quotations.show', $quotation)
                ->with('error', 'Invoice is available after the quotation is approved.');
        }
OLD
,
    <<<'NEW'
    public function downloadInvoice(Quotation $quotation)
    {
        $file = $this->invoiceFile($quotation);
        if (is_array($file)) {
            return redirect()
                ->route('crm.quotations.show', $quotation)
                ->with('error', $file['error']);
        }

        return $file;
    }

    protected function invoiceFile(Quotation $quotation)
    {
        if (!$this->quotationIsApproved($quotation)) {
            return ['error' => 'Invoice is available after the quotation is approved.'];
        }
NEW
,
    $src
);

function rewriteMail(string $src, string $fromName, string $toName, string $wrapper): string
{
    $needle = "    public function {$fromName}(Request \$request)\r\n    {";
    $pos = strpos($src, $needle);
    if ($pos === false) {
        fwrite(STDERR, "missing {$fromName}\n");
        return $src;
    }
    $i = $pos + strlen($needle) - 1;
    $depth = 0;
    $len = strlen($src);
    for (; $i < $len; $i++) {
        if ($src[$i] === '{') {
            $depth++;
        } elseif ($src[$i] === '}') {
            $depth--;
            if ($depth === 0) {
                $i++;
                break;
            }
        }
    }
    $body = substr($src, $pos, $i - $pos);
    $body = str_replace('public function ' . $fromName, 'protected function ' . $toName, $body);
    $body = preg_replace(
        "/return back\\(\\)->with\\('error',\\s*(.+?)\\);/s",
        "return ['error' => $1];",
        $body
    );
    $body = preg_replace(
        "/return back\\(\\)->with\\('success',\\s*(.+?)\\);/s",
        "return ['message' => $1];",
        $body
    );

    return substr($src, 0, $pos) . $wrapper . $body . substr($src, $i);
}

$src = rewriteMail($src, 'sendInvoice', 'sendInvoiceMail', <<<'PHP'
    public function sendInvoice(Request $request)
    {
        $result = $this->sendInvoiceMail($request);

        return back()->with(!empty($result['error']) ? 'error' : 'success', $result['error'] ?? $result['message']);
    }

PHP);

$src = rewriteMail($src, 'send', 'sendQuotationMail', <<<'PHP'
    public function send(Request $request)
    {
        $result = $this->sendQuotationMail($request);

        return back()->with(!empty($result['error']) ? 'error' : 'success', $result['error'] ?? $result['message']);
    }

PHP);

file_put_contents($path, $src);
echo "done\n";
