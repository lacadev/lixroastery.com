import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	InspectorControls,
	RichText,
	MediaUpload,
	MediaUploadCheck,
} from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	SelectControl,
	RangeControl,
	RadioControl,
	Button,
	ColorPicker,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { useInserterPreview, BlockPreviewMock } from '../../utils/preview';
import {
	ResponsiveRangeControl,
	ResponsiveSelectControl,
	ContainerModeControl,
	getBlockLayoutClass,
} from '../../utils/inspector-panels';
import {
	FontSizeControls,
	HeadingTagControl,
	getFontSizeVars,
} from '../../utils/typography';
import previewImage from './preview.png';

// Section ngoài LUÔN container-fluid — độ rộng lưới thẻ điều chỉnh riêng qua
// maxWidth (%) + contentAlign (giống hệt block Container).
const MARGIN_MAP = {
	left: '0 auto 0 0',
	center: '0 auto',
	right: '0 0 0 auto',
};

const MAX_WIDTH_KEYS = {
	pc: 'maxWidth',
	tablet: 'maxWidthTablet',
	mobile: 'maxWidthMobile',
};

const CONTENT_ALIGN_KEYS = {
	pc: 'contentAlign',
	tablet: 'contentAlignTablet',
	mobile: 'contentAlignMobile',
};

const TITLE_ALIGN_OPTIONS = [
	{ label: __( 'Căn giữa (mặc định)', 'laca' ), value: 'center' },
	{ label: __( 'Căn trái', 'laca' ), value: 'left' },
	{ label: __( 'Căn phải', 'laca' ), value: 'right' },
];

const DESC_ALIGN_OPTIONS = [
	{ label: __( 'Căn giữa (mặc định)', 'laca' ), value: 'center' },
	{ label: __( 'Căn trái', 'laca' ), value: 'left' },
	{ label: __( 'Căn phải', 'laca' ), value: 'right' },
	{ label: __( 'Căn đều', 'laca' ), value: 'justify' },
];

// Áp chung cho mọi thẻ trong lưới (không theo từng item).
const FONT_SIZE_FIELDS = [
	{
		name: 'icg-title',
		attr: 'titleFontSize',
		label: __( 'Tiêu đề thẻ', 'laca' ),
		max: 80,
	},
	{
		name: 'icg-desc',
		attr: 'descFontSize',
		label: __( 'Mô tả thẻ', 'laca' ),
		max: 40,
	},
	{
		name: 'icg-button',
		attr: 'buttonFontSize',
		label: __( 'Chữ nút', 'laca' ),
		max: 40,
	},
];

function ImagePicker( { imageUrl, imageId, onSelect } ) {
	return (
		<MediaUploadCheck>
			<MediaUpload
				onSelect={ onSelect }
				allowedTypes={ [ 'image' ] }
				value={ imageId }
				render={ ( { open } ) => (
					<div style={ { marginBottom: 8 } }>
						{ imageUrl && (
							<img
								src={ imageUrl }
								alt=""
								style={ {
									width: '100%',
									maxHeight: 100,
									objectFit: 'cover',
									marginBottom: 4,
									borderRadius: 4,
								} }
							/>
						) }
						<Button
							variant="secondary"
							onClick={ open }
							style={ { fontSize: 11 } }
						>
							{ imageUrl
								? __( 'Đổi ảnh', 'laca' )
								: __( 'Chọn ảnh', 'laca' ) }
						</Button>
					</div>
				) }
			/>
		</MediaUploadCheck>
	);
}

export default function Edit( { attributes, setAttributes } ) {
	const isPreview = useInserterPreview( attributes );

	const {
		containerMode = 'inherit',
		maxWidth,
		maxWidthTablet,
		maxWidthMobile,
		contentAlign,
		contentAlignTablet,
		contentAlignMobile,
		columns,
		layoutMode,
		aspectRatio,
		bgColor,
		titleAlign = 'center',
		descAlign = 'center',
		buttonText = '',
		buttonLink = '',
		buttonTarget = '_self',
		items,
		titleTag = 'h3',
	} = attributes;

	const layoutClass = getBlockLayoutClass( containerMode );
	const blockProps = useBlockProps( {
		className: `container-fluid ${ layoutClass }`.trim(),
	} );
	const isCheckerboard = layoutMode === 'checkerboard';
	const maxWidthStyle = {
		'--mw-pc': `${ maxWidth }%`,
		'--mw-tablet': `${ maxWidthTablet }%`,
		'--mw-mobile': `${ maxWidthMobile }%`,
		'--align-margin-pc': MARGIN_MAP[ contentAlign ] || MARGIN_MAP.center,
		'--align-margin-tablet':
			MARGIN_MAP[ contentAlignTablet ] || MARGIN_MAP.center,
		'--align-margin-mobile':
			MARGIN_MAP[ contentAlignMobile ] || MARGIN_MAP.center,
	};

	// Thu gọn/mở rộng từng thẻ trong panel Inspector — nhiều thẻ xếp dài rất
	// khó quản lý, mặc định mở (false = đang mở) để không đổi hành vi cũ khi
	// mới có 1-2 thẻ (cùng pattern đã dùng ở block-content-rows). Phải đặt
	// TRƯỚC early return isPreview bên dưới — hook không được gọi có điều
	// kiện (react-hooks/rules-of-hooks).
	const [ collapsedItems, setCollapsedItems ] = useState( {} );
	const toggleItemCollapse = ( index ) =>
		setCollapsedItems( ( prev ) => ( {
			...prev,
			[ index ]: ! prev[ index ],
		} ) );

	if ( isPreview ) {
		return (
			<BlockPreviewMock
				kicker={ __( 'Image Card Grid', 'laca' ) }
				title={ __( 'Lưới thẻ hình ảnh', 'laca' ) }
				columns={ columns || 3 }
				images={ ( items || [] ).map( ( item ) => item.imageUrl ) }
				image={ previewImage }
			/>
		);
	}

	const updateItem = ( index, field, value ) => {
		const next = [ ...items ];
		next[ index ] = { ...next[ index ], [ field ]: value };
		setAttributes( { items: next } );
	};

	const removeItem = ( index ) => {
		setAttributes( { items: items.filter( ( _, i ) => i !== index ) } );
	};

	const addItem = () => {
		setAttributes( {
			items: [
				...items,
				{
					imageId: 0,
					imageUrl: '',
					title: '',
					desc: '',
					link: '',
					linkTarget: '_self',
				},
			],
		} );
	};

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Bố cục', 'laca' ) }
					initialOpen={ true }
				>
					<ContainerModeControl
						value={ containerMode }
						onChange={ ( v ) =>
							setAttributes( { containerMode: v } )
						}
					/>
					<ResponsiveRangeControl
						label={ __( 'Kích thước tối đa (%)', 'laca' ) }
						help={ __(
							'Mobile mặc định full width — chỉnh riêng nếu muốn khác.',
							'laca'
						) }
						min={ 10 }
						max={ 100 }
						valuesByDevice={ {
							pc: maxWidth,
							tablet: maxWidthTablet,
							mobile: maxWidthMobile,
						} }
						onChange={ ( device, v ) =>
							setAttributes( { [ MAX_WIDTH_KEYS[ device ] ]: v } )
						}
					/>
					<RadioControl
						label={ __( 'Kiểu bố cục', 'laca' ) }
						selected={ layoutMode }
						options={ [
							{ label: __( 'Lưới đều', 'laca' ), value: 'grid' },
							{
								label: __(
									'Xen kẽ vuông — chữ nhật (2 cột)',
									'laca'
								),
								value: 'checkerboard',
							},
							{
								label: __( 'Thanh trượt (Carousel)', 'laca' ),
								value: 'carousel',
							},
						] }
						onChange={ ( v ) => setAttributes( { layoutMode: v } ) }
					/>
					{ isCheckerboard ? (
						<p
							style={ {
								fontSize: '11px',
								color: '#666',
								margin: '4px 0 12px',
							} }
						>
							{ __(
								'Kiểu này luôn dùng 2 cột, tự xen kẽ ô vuông (1:1) — ô chữ nhật (4:5) theo vị trí, không cần chọn số cột/tỉ lệ hình. Ô chữ nhật đứng sẽ cao hơn ô vuông cùng chiều rộng — đây là kết quả tất nhiên của việc xen 2 tỉ lệ khác nhau, không phải lỗi.',
								'laca'
							) }
						</p>
					) : (
						<>
							<RangeControl
								label={ __( 'Số cột', 'laca' ) }
								value={ columns }
								min={ 2 }
								max={ 4 }
								onChange={ ( v ) =>
									setAttributes( { columns: v } )
								}
							/>
							<SelectControl
								label={ __( 'Tỉ lệ hình', 'laca' ) }
								value={ aspectRatio }
								options={ [
									{ label: '1:1', value: '1:1' },
									{ label: '4:3', value: '4:3' },
									{ label: '3:4', value: '3:4' },
									{ label: '16:9', value: '16:9' },
									{ label: '9:16', value: '9:16' },
								] }
								onChange={ ( v ) =>
									setAttributes( { aspectRatio: v } )
								}
							/>
						</>
					) }
				</PanelBody>

				<PanelBody
					title={ __( 'Căn lề', 'laca' ) }
					initialOpen={ true }
				>
					<ResponsiveSelectControl
						label={ __( 'Vị trí khung', 'laca' ) }
						options={ [
							{ label: __( 'Trái', 'laca' ), value: 'left' },
							{ label: __( 'Giữa', 'laca' ), value: 'center' },
							{ label: __( 'Phải', 'laca' ), value: 'right' },
						] }
						valuesByDevice={ {
							pc: contentAlign,
							tablet: contentAlignTablet,
							mobile: contentAlignMobile,
						} }
						onChange={ ( device, v ) =>
							setAttributes( {
								[ CONTENT_ALIGN_KEYS[ device ] ]: v,
							} )
						}
					/>
					<SelectControl
						label={ __( 'Căn lề tiêu đề thẻ', 'laca' ) }
						value={ titleAlign }
						options={ TITLE_ALIGN_OPTIONS }
						onChange={ ( v ) => setAttributes( { titleAlign: v } ) }
					/>
					<SelectControl
						label={ __( 'Căn lề nội dung (mô tả) thẻ', 'laca' ) }
						value={ descAlign }
						options={ DESC_ALIGN_OPTIONS }
						onChange={ ( v ) => setAttributes( { descAlign: v } ) }
					/>
				</PanelBody>

				<PanelBody
					title={ __( 'Nút hành động', 'laca' ) }
					initialOpen={ Boolean( buttonText ) }
				>
					<TextControl
						label={ __( 'Nhãn nút', 'laca' ) }
						value={ buttonText }
						onChange={ ( v ) => setAttributes( { buttonText: v } ) }
						help={ __(
							'Để trống nếu không muốn hiển thị nút dưới lưới ảnh.',
							'laca'
						) }
					/>
					{ Boolean( buttonText ) && (
						<>
							<TextControl
								label={ __( 'Liên kết nút', 'laca' ) }
								value={ buttonLink }
								onChange={ ( v ) =>
									setAttributes( { buttonLink: v } )
								}
							/>
							<SelectControl
								label={ __( 'Mở liên kết', 'laca' ) }
								value={ buttonTarget }
								options={ [
									{
										label: __( 'Cùng tab (_self)', 'laca' ),
										value: '_self',
									},
									{
										label: __( 'Tab mới (_blank)', 'laca' ),
										value: '_blank',
									},
								] }
								onChange={ ( v ) =>
									setAttributes( { buttonTarget: v } )
								}
							/>
						</>
					) }
				</PanelBody>

				<PanelBody
					title={ __( 'Danh sách thẻ', 'laca' ) }
					initialOpen={ true }
				>
					{ items.map( ( item, index ) => {
						const isCollapsed = !! collapsedItems[ index ];
						const plainTitle = ( item.title || '' ).replace(
							/<[^>]*>/g,
							''
						);
						return (
							<div
								key={ index }
								style={ {
									border: '1px solid #ddd',
									borderRadius: 4,
									padding: 10,
									marginBottom: 10,
								} }
							>
								<Button
									onClick={ () =>
										toggleItemCollapse( index )
									}
									style={ {
										width: '100%',
										display: 'flex',
										justifyContent: 'space-between',
										alignItems: 'center',
										padding: 0,
										fontSize: '11px',
										fontWeight: 600,
										marginBottom: isCollapsed ? 0 : 6,
									} }
									aria-expanded={ ! isCollapsed }
								>
									<span>
										{ __( 'Thẻ', 'laca' ) } { index + 1 }
										{ plainTitle
											? ` — ${ plainTitle }`
											: '' }
									</span>
									<span aria-hidden="true">
										{ isCollapsed ? '▸' : '▾' }
									</span>
								</Button>

								{ ! isCollapsed && (
									<>
										<ImagePicker
											imageUrl={ item.imageUrl }
											imageId={ item.imageId }
											onSelect={ ( media ) => {
												const next = [ ...items ];
												next[ index ] = {
													...next[ index ],
													imageId: media.id,
													imageUrl: media.url,
												};
												setAttributes( {
													items: next,
												} );
											} }
										/>
										<TextControl
											label={ __( 'Đường dẫn', 'laca' ) }
											value={ item.link }
											onChange={ ( v ) =>
												updateItem( index, 'link', v )
											}
											placeholder="https://…"
										/>
										<SelectControl
											label={ __(
												'Mở liên kết',
												'laca'
											) }
											value={ item.linkTarget || '_self' }
											options={ [
												{
													label: __(
														'Cùng tab (mặc định)',
														'laca'
													),
													value: '_self',
												},
												{
													label: __(
														'Tab mới',
														'laca'
													),
													value: '_blank',
												},
											] }
											onChange={ ( v ) =>
												updateItem(
													index,
													'linkTarget',
													v
												)
											}
										/>
										<Button
											variant="secondary"
											isDestructive
											onClick={ () =>
												removeItem( index )
											}
										>
											{ __( 'Xóa thẻ này', 'laca' ) }
										</Button>
									</>
								) }
							</div>
						);
					} ) }
					<Button variant="primary" onClick={ addItem }>
						{ __( '+ Thêm thẻ', 'laca' ) }
					</Button>
				</PanelBody>

				<PanelBody
					title={ __( 'Kiểu chữ', 'laca' ) }
					initialOpen={ false }
				>
					<HeadingTagControl
						label={ __( 'Thẻ tiêu đề thẻ', 'laca' ) }
						value={ titleTag }
						onChange={ ( v ) => setAttributes( { titleTag: v } ) }
					/>
					<FontSizeControls
						attributes={ attributes }
						setAttributes={ setAttributes }
						fields={ FONT_SIZE_FIELDS }
					/>
				</PanelBody>

				<PanelBody
					title={ __( 'Giao diện', 'laca' ) }
					initialOpen={ false }
				>
					<p
						style={ {
							fontSize: '0.8rem',
							fontWeight: 600,
							marginBottom: '0.5rem',
						} }
					>
						{ __(
							'Màu nền placeholder (khi thẻ chưa có ảnh)',
							'laca'
						) }
					</p>
					<ColorPicker
						color={ bgColor }
						onChange={ ( v ) => setAttributes( { bgColor: v } ) }
						enableAlpha={ false }
					/>
				</PanelBody>
			</InspectorControls>

			<section
				{ ...blockProps }
				style={ {
					...blockProps.style,
					...getFontSizeVars( attributes, FONT_SIZE_FIELDS ),
				} }
			>
				<div className="container-fluid">
					<div
						className="block-image-card-grid__maxwidth"
						style={ maxWidthStyle }
					>
						<div
							className={
								layoutMode === 'carousel'
									? 'block-image-card-grid__carousel-wrap'
									: ''
							}
						>
							<div
								className={
									'block-image-card-grid__grid' +
									( isCheckerboard
										? ' block-image-card-grid__grid--checkerboard'
										: '' ) +
									( layoutMode === 'carousel'
										? ' block-image-card-grid__grid--carousel'
										: '' )
								}
								style={
									isCheckerboard
										? undefined
										: {
												'--icg-columns': columns,
												'--icg-ratio':
													aspectRatio.replace(
														':',
														'/'
													),
										  }
								}
							>
								{ items.map( ( item, index ) => {
									const isTall =
										isCheckerboard &&
										Boolean(
											( Math.floor( index / 2 ) +
												index ) %
												2
										);
									return (
										<div
											className="block-image-card-grid__card"
											key={ index }
											style={
												isCheckerboard
													? {
															gridColumn: `span ${
																isTall ? 6 : 4
															}`,
													  }
													: undefined
											}
										>
											<div
												className={
													'block-image-card-grid__image' +
													( isTall
														? ' block-image-card-grid__image--tall'
														: '' )
												}
												style={ {
													background: item.imageUrl
														? undefined
														: bgColor,
												} }
											>
												{ item.imageUrl && (
													<img
														src={ item.imageUrl }
														alt=""
													/>
												) }
												<div className="block-image-card-grid__overlay" />
												<div className="block-image-card-grid__content">
													<RichText
														tagName={ titleTag }
														className={
															'block-image-card-grid__title block-image-card-grid__title--' +
															titleAlign
														}
														value={ item.title }
														onChange={ ( v ) =>
															updateItem(
																index,
																'title',
																v
															)
														}
														placeholder={ __(
															'Tiêu đề…',
															'laca'
														) }
														allowedFormats={ [] }
													/>
													<RichText
														tagName="p"
														className={
															'block-image-card-grid__desc block-image-card-grid__desc--' +
															descAlign
														}
														value={ item.desc }
														onChange={ ( v ) =>
															updateItem(
																index,
																'desc',
																v
															)
														}
														placeholder={ __(
															'Mô tả…',
															'laca'
														) }
													/>
												</div>
											</div>
										</div>
									);
								} ) }
							</div>
							{ layoutMode === 'carousel' && (
								<div className="block-image-card-grid__nav">
									<button
										type="button"
										className="block-image-card-grid__btn block-image-card-grid__btn--prev"
									>
										{ __( 'Trước', 'laca' ) }
									</button>
									<button
										type="button"
										className="block-image-card-grid__btn block-image-card-grid__btn--next"
									>
										{ __( 'Sau', 'laca' ) }
									</button>
								</div>
							) }
						</div>
						{ Boolean( buttonText ) && (
							<div className="block-image-card-grid__action">
								<span className="block-cta-section__link">
									{ buttonText }
								</span>
							</div>
						) }
					</div>
				</div>
			</section>
		</>
	);
}
