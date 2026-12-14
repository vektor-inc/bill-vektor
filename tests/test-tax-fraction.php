<?php
/**
 * 消費税の端数処理と選択肢の検証テスト。
 *
 * @package BillVektor
 */
class TaxFractionTest extends WP_UnitTestCase {

	/**
	 * 許可されないコールバックの呼び出し回数。
	 *
	 * @var int
	 */
	public static $callback_count = 0;

	/**
	 * 呼び出しを検知するテスト用コールバック。
	 *
	 * @param float $tax 消費税額。
	 * @return float 消費税額。
	 */
	public static function record_tax_callback( $tax ) {
		++self::$callback_count;
		return $tax;
	}

	/**
	 * 保存済みの端数処理を検証し、未許可の処理を呼ばないことを確認する。
	 *
	 * @return void
	 */
	public function test_bill_vektor_invoice_each_tax() {
		$cases = array(
			array(
				'test_condition_name' => '四捨五入',
				'value'               => 'round',
				'tax'                 => array( 10.0, 11.0 ),
			),
			array(
				'test_condition_name' => '切り上げ',
				'value'               => 'ceil',
				'tax'                 => array( 11.0, 11.0 ),
			),
			array(
				'test_condition_name' => '切り捨て',
				'value'               => 'floor',
				'tax'                 => array( 10.0, 10.0 ),
			),
			array(
				'test_condition_name' => '未設定は四捨五入',
				'value'               => null,
				'tax'                 => array( 10.0, 11.0 ),
			),
			array(
				'test_condition_name' => '空文字は四捨五入',
				'value'               => '',
				'tax'                 => array( 10.0, 11.0 ),
			),
			array(
				'test_condition_name' => '未許可の関数は呼ばない',
				'value'               => 'TaxFractionTest::record_tax_callback',
				'tax'                 => array( 10.0, 11.0 ),
			),
			array(
				'test_condition_name' => '配列の関数は呼ばない',
				'value'               => array( 'TaxFractionTest', 'record_tax_callback' ),
				'tax'                 => array( 10.0, 11.0 ),
			),
			array(
				'test_condition_name' => '大文字は四捨五入',
				'value'               => 'CEIL',
				'tax'                 => array( 10.0, 11.0 ),
			),
			array(
				'test_condition_name' => '不明な値は四捨五入',
				'value'               => 'invalid',
				'tax'                 => array( 10.0, 11.0 ),
			),
		);

		// 請求書と見積書で、四捨五入の境界の前後を確認する。
		self::$callback_count = 0;
		foreach ( array( 'bill', 'estimate' ) as $post_type ) {
			$post = self::factory()->post->create_and_get( array( 'post_type' => $post_type ) );
			foreach ( $cases as $case ) {
				delete_post_meta( $post->ID, 'bill_tax_fraction' );
				if ( null !== $case['value'] ) {
					update_post_meta( $post->ID, 'bill_tax_fraction', $case['value'] );
				}
				foreach ( array( 104, 106 ) as $index => $price ) {
					update_post_meta(
						$post->ID,
						'bill_items',
						array(
							array(
								'name'     => '品目',
								'count'    => 1,
								'price'    => $price,
								'tax-rate' => '10%',
								'tax-type' => 'tax_excluded',
							),
						)
					);
					$actual = bill_vektor_invoice_each_tax( $post );
					$this->assertSame( $case['tax'][ $index ], $actual['10%']['tax'], $case['test_condition_name'] );
					$this->assertSame( $price + $case['tax'][ $index ], $actual['10%']['total'], $case['test_condition_name'] );
					$this->assertSame( 0, self::$callback_count, '未許可の関数が呼ばれないこと' );
				}
			}
		}
	}

	/**
	 * radio の選択肢外の値を保存せず、他の入力欄を保存できることを確認する。
	 *
	 * @return void
	 */
	public function test_save_cf_value() {
		$original_post      = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$original_user      = get_current_user_id();
		$original_post_data = $_POST;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$GLOBALS['post'] = self::factory()->post->create_and_get();
		$post_id = $GLOBALS['post']->ID;
		$fields = array(
			'bill_tax_fraction' => array( 'type' => 'radio', 'options' => array( 'round' => '四捨五入', 'ceil' => '切り上げ', 'floor' => '切り捨て' ) ),
			'test_numeric_radio' => array( 'type' => 'radio', 'options' => array( 0 => 'なし', 8 => '8%', 10 => '10%' ) ),
			'test_text' => array( 'type' => 'text' ),
			'test_select' => array( 'type' => 'select', 'options' => array( 123 => '取引先' ) ),
		);
		$cases = array(
			array(
				'test_condition_name' => '四捨五入を保存',
				'value'               => 'round',
				'expected'            => 'round',
			),
			array(
				'test_condition_name' => '切り上げを保存',
				'value'               => 'ceil',
				'expected'            => 'ceil',
			),
			array(
				'test_condition_name' => '切り捨てを保存',
				'value'               => 'floor',
				'expected'            => 'floor',
			),
			array(
				'test_condition_name' => '不正な値は既存値を維持',
				'value'               => 'invalid',
				'expected'            => null,
			),
			array(
				'test_condition_name' => '配列は既存値を維持',
				'value'               => array( 'round' ),
				'expected'            => null,
			),
			array(
				'test_condition_name' => '空文字は既存値を維持',
				'value'               => '',
				'expected'            => null,
			),
			array(
				'test_condition_name' => '未送信は既存値を維持',
				'value'               => null,
				'expected'            => null,
			),
		);

		try {
			// 不正値を新規保存せず、既存の設定も変更しない。
			foreach ( array( false, true ) as $has_existing ) {
				foreach ( $cases as $case ) {
					delete_post_meta( $post_id, 'bill_tax_fraction' );
					if ( $has_existing ) {
						update_post_meta( $post_id, 'bill_tax_fraction', 'ceil' );
					}
					$_POST = array( 'noncename__fields' => wp_create_nonce( 'bill_vektor_custom_field_builder' ), 'test_text' => '本文', 'test_select' => '123' );
					if ( null !== $case['value'] ) {
						$_POST['bill_tax_fraction'] = $case['value'];
					}
					VK_Custom_Field_Builder::save_cf_value( $fields );
					$expected = null === $case['expected'] ? ( $has_existing ? 'ceil' : '' ) : $case['expected'];
					$this->assertSame( $expected, get_post_meta( $post_id, 'bill_tax_fraction', true ), $case['test_condition_name'] );
					$this->assertSame( '本文', get_post_meta( $post_id, 'test_text', true ) );
					$this->assertSame( '123', get_post_meta( $post_id, 'test_select', true ) );
				}
			}

			// 数値キーは通常の POST の文字列として保存できる。
			foreach ( array( '0', '8', '10' ) as $value ) {
				$_POST['test_numeric_radio'] = $value;
				VK_Custom_Field_Builder::save_cf_value( $fields );
				$this->assertSame( $value, get_post_meta( $post_id, 'test_numeric_radio', true ) );
			}
		} finally {
			$_POST = $original_post_data;
			$GLOBALS['post'] = $original_post;
			wp_set_current_user( $original_user );
		}
	}
}
