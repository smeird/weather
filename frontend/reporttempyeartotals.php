<?php
include('header.php');
require_once '../dbconn.php';

$sql = "WITH readings AS (
          SELECT (to_timestamp(dateTime) AT TIME ZONE 'Europe/London')::date AS day,
                 CASE WHEN usUnits = 1 THEN (outTemp - 32) * 5.0 / 9 ELSE outTemp END AS temp
          FROM archive WHERE outTemp IS NOT NULL
        ), daily AS (
          SELECT day, AVG(temp) AS mean, MAX(temp) AS high, MIN(temp) AS low
          FROM readings GROUP BY day
        )
        SELECT EXTRACT(year FROM day) AS year, EXTRACT(month FROM day) AS month,
               COUNT(*) AS days, SUM(mean) AS total, MAX(high) AS max_temp, MIN(low) AS min_temp
        FROM daily GROUP BY 1, 2 ORDER BY 1, 2";
$result = db_query($sql);
$data = $years = $annual = [];
$currentYear = (int)(new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y');
$recordHigh = null; $recordLow = null; $sum = 0; $count = 0;
$monthlyHigh = $monthlyLow = [];
while ($row = db_fetch_assoc($result)) {
  $year = (int)$row['year']; $month = (int)$row['month'];
  $days = (int)$row['days'];
  $total = (float)$row['total'];
  $annual[$year] ??= ['total'=>0, 'days'=>0, 'months'=>0];
  $annual[$year]['total'] += $total;
  $annual[$year]['days'] += $days;
  if ($days >= 0.9 * (int)date('t', mktime(12, 0, 0, $month, 1, $year))) {
    $annual[$year]['months']++;
  }
  $data[$year][$month] = ['avg'=>round($total / $days, 1),'max'=>round((float)$row['max_temp'], 1),'min'=>round((float)$row['min_temp'], 1)];
  $years[$year] = true; $sum += $total; $count += $days;
  $high = $data[$year][$month]['max'];
  $low = $data[$year][$month]['min'];
  $recordHigh = max($recordHigh ?? $high, $high);
  $recordLow = min($recordLow ?? $low, $low);
  $monthlyHigh[$month] = max($monthlyHigh[$month] ?? $high, $high);
  $monthlyLow[$month] = min($monthlyLow[$month] ?? $low, $low);
}
db_free_result($result);
$years = array_keys($years); sort($years); $latestYear = end($years);
$since = (int)($_GET['since'] ?? 0);
if (!isset($annual[$since])) $since = $years[0] ?? 0;
$ranked = $partial = [];
foreach ($annual as $year => $stats) {
  if ($year < $since) continue;
  $mean = round($stats['total'] / $stats['days'], 2);
  if ($year < $currentYear && $stats['months'] === 12) {
    $ranked[$year] = $mean;
  } else {
    $partial[$year] = $mean;
  }
}
arsort($ranked);
$latestAverage = $latestYear ? $annual[$latestYear]['total'] / $annual[$latestYear]['days'] : null;
$series = [];
foreach ($years as $year) {
  $points = [];
  for ($month=1; $month<=12; $month++) $points[] = isset($data[$year][$month]) ? $data[$year][$month]['avg'] : null;
  $series[] = ['name'=>(string)$year,'data'=>$points,'visible'=>$year >= $latestYear - 3];
}
?>
<main class="annual-workspace">
  <header class="annual-header">
    <div><span class="annual-eyebrow">Annual reports · Temperature</span><h1>Temperature yearbook</h1><p>Compare monthly means and observed temperature envelopes across the complete station archive.</p></div>
    <nav class="annual-switcher" aria-label="Annual report type"><a aria-current="page" href="/reporttempyeartotals.php"><i class="fas fa-temperature-half"></i> Temperature</a><a href="/reportrainyeartotals.php"><i class="fas fa-cloud-rain"></i> Rain</a><a href="/reportwindyeartotals.php"><i class="fas fa-wind"></i> Wind</a></nav>
  </header>
  <section class="annual-kpis" aria-label="Temperature summary">
    <div class="annual-kpi" style="--kpi-accent:#2563eb"><span>Archive mean</span><strong><?php echo $count ? number_format($sum/$count,1) : '—'; ?></strong><small>°C</small></div>
    <div class="annual-kpi" style="--kpi-accent:#dc5b49"><span>Record high</span><strong><?php echo $recordHigh === null ? '—' : number_format($recordHigh,1); ?></strong><small>°C</small></div>
    <div class="annual-kpi" style="--kpi-accent:#3b82c4"><span>Record low</span><strong><?php echo $recordLow === null ? '—' : number_format($recordLow,1); ?></strong><small>°C</small></div>
    <div class="annual-kpi" style="--kpi-accent:#0891b2"><span><?php echo $latestYear; ?> mean to date</span><strong><?php echo $latestAverage === null ? '—' : number_format($latestAverage,1); ?></strong><small>°C</small></div>
  </section>
  <section class="annual-table-panel" id="yearly" aria-labelledby="yearly-title">
    <div class="annual-panel-header" style="flex-wrap:wrap">
      <div>
        <h2 id="yearly-title">Hottest and coldest years</h2>
        <p style="font-size:.8rem">Annual means of daily averages in °C, warmest first. Rankings require a finished year with readings on at least 90% of days in every month.</p>
      </div>
      <?php if ($years) { ?>
        <form action="#yearly" method="get">
          <label>From <select name="since" style="color:#173654;background:white">
            <?php foreach ($years as $year) { ?>
              <option <?= $year === $since ? 'selected' : '' ?>><?= $year ?></option>
            <?php } ?>
          </select></label>
          <button class="rounded px-3 py-1" style="background:#1759af;color:white" type="submit">Compare</button>
        </form>
      <?php } ?>
    </div>
    <?php if (count(array_unique($ranked)) < 2) { ?>
      <p class="p-4"><?= !$ranked ? 'No years qualify for ranking.' : (count($ranked) === 1 ? 'Only one year qualifies for ranking.' : 'All qualifying years are tied.') ?></p>
    <?php } else { ?>
      <div class="year-extremes">
        <?php foreach (['Hottest'=>max($ranked), 'Coldest'=>min($ranked)] as $label => $value) { ?>
          <div class="year-extreme" style="--accent:<?= $label === 'Hottest' ? '#dc5b49' : '#3b82c4' ?>">
            <div>
              <span><?= $label ?></span>
              <b><?= implode(', ', array_keys($ranked, $value, true)) ?></b>
            </div>
            <strong><?= number_format($value, 2) ?> <small>°C</small></strong>
          </div>
        <?php } ?>
      </div>
    <?php } ?>
    <?php if ($annual) { ?>
      <div class="annual-table-scroll">
        <table class="annual-table" style="font-size:.85rem" aria-label="Yearly temperature comparison">
          <thead><tr><th>Year</th><th>Mean °C</th><th>Days</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($ranked + array_reverse($partial, true) as $year => $mean) { ?>
              <tr>
                <th scope="row"><?= $year ?></th>
                <td><?= number_format($mean, 2) ?></td>
                <td><?= $annual[$year]['days'] ?></td>
                <td><?= isset($ranked[$year]) ? 'Ranked' : ($year === $currentYear ? 'To date' : 'Partial') ?></td>
              </tr>
            <?php } ?>
          </tbody>
        </table>
      </div>
    <?php } ?>
  </section>
  <section class="annual-chart-panel"><div class="annual-panel-header"><div><h2>Monthly mean comparison</h2><p>Latest four years shown · use the legend to reveal earlier years</p></div></div><div id="annual-temp-chart" class="annual-chart"></div></section>
  <section class="annual-table-panel"><div class="annual-panel-header"><div><h2>Monthly detail</h2><p>Avg / high / low in °C · monthly archive extremes are highlighted</p></div></div><div class="annual-table-scroll"><table class="annual-table"><thead><tr><th class="month-cell" rowspan="2">Month</th><?php foreach($years as $year){ ?><th colspan="3"><?php echo $year; ?></th><?php } ?></tr><tr><?php foreach($years as $year){ ?><th>Avg</th><th>High</th><th>Low</th><?php } ?></tr></thead><tbody>
  <?php for($month=1;$month<=12;$month++){ ?><tr><td class="month-cell"><?php echo date('F',mktime(0,0,0,$month,10)); ?></td><?php foreach($years as $year){ $cell=$data[$year][$month]??null; if(!$cell){ ?><td>—</td><td>—</td><td>—</td><?php }else{ ?><td><?php echo number_format($cell['avg'],1); ?></td><td class="<?php echo $cell['max']===$monthlyHigh[$month]?'is-high':''; ?>"><?php echo number_format($cell['max'],1); ?></td><td class="<?php echo $cell['min']===$monthlyLow[$month]?'is-low':''; ?>"><?php echo number_format($cell['min'],1); ?></td><?php }} ?></tr><?php } ?>
  </tbody></table></div></section>
</main>
<script>document.addEventListener('DOMContentLoaded',function(){WeatherCharts.chart('annual-temp-chart',{chart:{type:'spline',backgroundColor:'transparent',spacing:[16,12,8,8]},title:{text:null},xAxis:{categories:<?php echo json_encode(array_map(fn($m)=>date('M',mktime(0,0,0,$m,10)),range(1,12))); ?>},yAxis:{title:{text:'Mean temperature (°C)'},startOnTick:false,endOnTick:false,minPadding:.1,maxPadding:.1},tooltip:{shared:true,valueSuffix:' °C'},legend:{align:'center',verticalAlign:'bottom'},plotOptions:{series:{marker:{enabled:false},lineWidth:2,connectNulls:false}},series:<?php echo json_encode($series); ?>.map((series, index) => ({
    ...series,
    color: WeatherCharts.getOptions().colors[index] ?? `hsl(${(index * 137.5) % 360}, 68%, 45%)`
  })),responsive:{rules:[{condition:{maxWidth:620},chartOptions:{yAxis:{title:{text:null}},legend:{itemStyle:{fontSize:'10px'}}}}]}});});</script>
<?php include('footer.php'); ?>
