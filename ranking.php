<?php
// ranking.php - NovaSektör v2 Toplam Komutan Puanı ve Liderlik Tablosu
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/core/RankingEngine.php';

$rankingEngine = new RankingEngine($pdo, $buildEngine, $techShipEngine);
$rankingData   = $rankingEngine->getCommanderRankings((int)$userId);
$rows          = $rankingData['rows'];
$myRank        = $rankingData['current_user_rank'];
?>

<style>
    .rank-header { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 14px 18px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
    .rank-header h2 { margin: 0; font-size: 17px; font-weight: 700; color: #f1f5f9; }
    .my-rank-pill { background: #090d16; border: 1px solid #38bdf8; border-radius: 7px; padding: 8px 14px; font-size: 12.5px; color: #e2e8f0; }
    .my-rank-pill strong { color: #38bdf8; }
    .rank-card { background: #0f172a; border: 1px solid #1e293b; border-radius: 8px; padding: 15px; }
    .rank-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    .rank-table th { text-align: left; color: #94a3b8; font-size: 10.5px; text-transform: uppercase; padding: 10px; border-bottom: 1px solid #1e293b; background: #090d16; }
    .rank-table td { padding: 10px; border-bottom: 1px solid #1e293b; color: #e2e8f0; }
    .rank-table tr.me-row { background: rgba(56, 189, 248, 0.12); }
    .pos-badge { display: inline-flex; align-items: center; justify-content: center; min-width: 28px; padding: 2px 7px; border-radius: 5px; font-weight: 800; font-size: 11.5px; background: #1e293b; color: #f8fafc; }
    .pos-1 { background: rgba(245, 158, 11, 0.22); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.45); }
    .pos-2 { background: rgba(148, 163, 184, 0.22); color: #e2e8f0; border: 1px solid rgba(148, 163, 184, 0.45); }
    .pos-3 { background: rgba(180, 83, 9, 0.22); color: #fdba74; border: 1px solid rgba(180, 83, 9, 0.45); }
    .score-total { font-weight: 800; color: #34d399; font-variant-numeric: tabular-nums; }
    .score-sub { color: #94a3b8; font-variant-numeric: tabular-nums; }
</style>

<div class="rank-header">
    <div>
        <h2>🏆 Sektör Komutan Sıralaması</h2>
        <span style="font-size:12px; color:#94a3b8;">
            Sıralama kriteri: <strong>Toplam Komutan Puanı</strong> (Bina + Araştırma + Filo Puanı · 1.000 Kaynak = 1 Puan)
        </span>
    </div>

    <?php if ($myRank): ?>
        <div class="my-rank-pill">
            Sıranız: <strong>#<?php echo (int)$myRank['rank']; ?></strong> / <?php echo count($rows); ?> ·
            Toplam Puan: <strong><?php echo number_format((float)$myRank['total_score'], 2); ?></strong>
        </div>
    <?php endif; ?>
</div>

<div class="rank-card">
    <div style="overflow-x:auto;">
        <table class="rank-table">
            <thead>
                <tr>
                    <th>Sıra</th>
                    <th>Komutan</th>
                    <th>Koloni</th>
                    <th>Bina Puanı</th>
                    <th>Araştırma Puanı</th>
                    <th>Filo Puanı</th>
                    <th>Toplam Komutan Puanı</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="7" style="text-align:center; color:#94a3b8; padding:18px;">
                            Sıralanacak komutan kaydı bulunamadı.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r):
                        $posClass = '';
                        if ((int)$r['rank'] === 1) $posClass = 'pos-1';
                        elseif ((int)$r['rank'] === 2) $posClass = 'pos-2';
                        elseif ((int)$r['rank'] === 3) $posClass = 'pos-3';
                    ?>
                        <tr class="<?php echo $r['is_current'] ? 'me-row' : ''; ?>">
                            <td>
                                <span class="pos-badge <?php echo $posClass; ?>">#<?php echo (int)$r['rank']; ?></span>
                            </td>
                            <td>
                                <strong><?php echo htmlspecialchars($r['username']); ?></strong>
                                <?php if ($r['is_current']): ?>
                                    <span style="color:#38bdf8; font-size:11px; font-weight:700; margin-left:6px;">(Siz)</span>
                                <?php endif; ?>
                            </td>
                            <td class="score-sub"><?php echo (int)$r['planet_count']; ?></td>
                            <td class="score-sub"><?php echo number_format((float)$r['building_score'], 2); ?></td>
                            <td class="score-sub"><?php echo number_format((float)$r['research_score'], 2); ?></td>
                            <td class="score-sub"><?php echo number_format((float)$r['fleet_score'], 2); ?></td>
                            <td class="score-total"><?php echo number_format((float)$r['total_score'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

    </main>
</div>
</body>
</html>