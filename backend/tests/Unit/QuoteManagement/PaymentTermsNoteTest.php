<?php

namespace Tests\Unit\QuoteManagement;

use App\Http\Requests\QuoteManagement\RespondToQuotationRequest;
use App\Repositories\QuoteManagement\QuotationRepository;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class PaymentTermsNoteTest extends TestCase
{
    public function test_typed_terms_are_kept_only_when_no_listed_term_is_chosen(): void
    {
        $note = ' Tạm ứng 30%, phần còn lại sau khi nhận hàng ';

        $this->assertSame(['', trim($note)], $this->terms(['payment_terms_code' => '', 'payment_terms_note' => $note]));
        $this->assertSame(['N30', ''], $this->terms(['payment_terms_code' => 'N30', 'payment_terms_note' => $note]));
        $this->assertSame(['', ''], $this->terms([]));
    }

    public function test_typed_terms_are_added_to_the_bravo_description_and_removed_when_read_back(): void
    {
        $note = "Tạm ứng 30%,\n còn lại 70%";
        foreach (['' => 'Thanh toán: Tạm ứng 30%, còn lại 70%', 'Giao tại kho' => 'Giao tại kho | Thanh toán: Tạm ứng 30%, còn lại 70%'] as $own => $stored) {
            $this->assertSame($stored, QuotationRepository::descriptionWithPaymentNote($own, $note));
            $this->assertSame($own, QuotationRepository::descriptionWithoutPaymentNote($stored, $note));
        }
        $this->assertSame('Giao tại kho', QuotationRepository::descriptionWithPaymentNote(' Giao tại kho ', ''));
        // A cancel reason or a text edited in Bravo stays as it is.
        $this->assertSame('Lý do hủy', QuotationRepository::descriptionWithoutPaymentNote('Lý do hủy', $note));
    }

    public function test_description_and_typed_terms_must_fit_the_bravo_field(): void
    {
        $prefix = mb_strlen(' | Thanh toán: ');
        $this->assertFalse($this->hasNoteError(str_repeat('ô', 100), str_repeat('ư', 154 - $prefix)));
        $this->assertTrue($this->hasNoteError(str_repeat('ô', 100), str_repeat('ư', 155 - $prefix)));
        $this->assertFalse($this->hasNoteError(str_repeat('ô', 100), str_repeat('ư', 155 - $prefix), 'N30'));
        $this->assertFalse($this->hasNoteError(null, null));
    }

    private function hasNoteError(?string $description, ?string $note, ?string $code = null): bool
    {
        $validator = Validator::make(['description' => $description, 'payment_terms_note' => $note, 'payment_terms_code' => $code], []);
        (new RespondToQuotationRequest)->withValidator($validator);

        return $validator->errors()->has('payment_terms_note');
    }

    /** @return array{string, string} */
    private function terms(array $input): array
    {
        $request = RespondToQuotationRequest::create('/', 'PUT', $input);
        $rules = array_intersect_key($request->rules(), ['payment_terms_code' => 1, 'payment_terms_note' => 1]);
        $request->setValidator(Validator::make($input, $rules));
        $header = $request->validatedHeader();

        return [$header['payment_terms_code'], $header['payment_terms_note']];
    }
}
