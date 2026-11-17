<?php
namespace Tests\Unit;
use App\Models\Package;
use Illuminate\Database\Eloquent\Collection;
use PHPUnit\Framework\TestCase;
/** Pure unsaved-model tests: no database, fixtures, migrations or notifications. */
class ConsolidationMemberCbmSerializationTest extends TestCase
{
 public function test_group_members_serialize_their_existing_computed_volume(): void
 {
  $rows=[[60,40,10,.024],[40,30,30,.036],[50,40,30,.060],[50,40,30,.060],
   [60,40,25,.060],[50,40,40,.080],[60,40,25,.060],[50,40,30,.060],[50,40,40,.080],[50,40,40,.080]];
  $members=new Collection(array_map(fn($r)=>new Package(['length_cm'=>$r[0],
   'width_cm'=>$r[1],'height_cm'=>$r[2],'received_quantity'=>1]),$rows));
  $payload=$members->each->append('cbm')->toArray();
  foreach($rows as $i=>$r){
   $this->assertArrayHasKey('cbm',$payload[$i]);
   $this->assertEqualsWithDelta($r[3],$payload[$i]['cbm'],.000001);
   $this->assertFalse($members[$i]->exists);
  }
  $this->assertEqualsWithDelta(.600,array_sum(array_column($payload,'cbm')),.000001);
 }
 public function test_quantity_fallback_and_missing_measurement_rules_are_preserved(): void
 {
  foreach([[2,null,.120],[null,3,.180],[null,null,.060]] as [$received,$expected,$want]){
   $p=new Package(['length_cm'=>50,'width_cm'=>40,'height_cm'=>30,
    'received_quantity'=>$received,'expected_quantity'=>$expected]);
   $this->assertEqualsWithDelta($want,$p->append('cbm')->toArray()['cbm'],.000001);
  }
  $p=new Package(['length_cm'=>50,'width_cm'=>40,'received_quantity'=>1]);
  $this->assertEqualsWithDelta(0,$p->append('cbm')->toArray()['cbm'],.000001);
 }
}
