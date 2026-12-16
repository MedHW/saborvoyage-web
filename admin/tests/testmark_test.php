<?php
declare(strict_types=1);
/* Deteccion de pagos de prueba de Payzone: gw_notice_test_reason(). Sin BD. Uso: php admin/tests/testmark_test.php */
$src = file_get_contents(dirname(__DIR__) . '/src/pay.php');
preg_match('/function gw_notice_test_reason\(array \$raw\): string \{.*?\n\}\n/s', $src, $m) or exit("funcion no encontrada\n");
eval($m[0]);
$cases = [
  [['merchantAccount' => 'ACME_TEST_01'], true], [['merchantAccount' => 'sabor-voyages'], false],
  [['test' => true], true], [['livemode' => false], true], [['livemode' => true], false],
  [['transactions' => [['maskedCard' => '411111******1111']]], true], [['transactions' => [['maskedCard' => '4111111111111111']]], true],
  [['transactions' => [['maskedCard' => '453201******9871']]], false], [[], false],
];
$bad = 0;
foreach ($cases as $i => [$raw, $want]) if ((gw_notice_test_reason($raw) !== '') !== $want) { echo "FALLO caso $i\n"; $bad++; }
echo $bad ? "$bad fallos\n" : "OK " . count($cases) . " casos\n"; exit($bad ? 1 : 0);
