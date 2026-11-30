<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Daily Personnel Attendance {{ $date->toDateString() }}</title>
<style>@page { size: A4 portrait; margin: 9mm; } body { margin: 0; } section.dtr { width: 184mm; display: block; }</style>
</head><body>@include('reports.daily-personnel._report')</body></html>
