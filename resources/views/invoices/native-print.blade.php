<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice {{ $inv['invoice_no'] }}</title>
@include('invoices._sheet-style')
<style>*{box-sizing:border-box}body{margin:0;background:white;font-family:Arial,sans-serif;color:#12303F}.sheet{box-shadow:none;margin:0;max-width:none;min-height:auto}@page{size:A4;margin:7mm}</style>
</head>
<body>
@include('invoices._sheet', ['inv' => $inv])
</body>
</html>
